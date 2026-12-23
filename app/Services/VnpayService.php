<?php

namespace App\Services;

use App\Enums\BookingStatus;
use App\Enums\PaymentStatus;
use App\Enums\UserRole;
use App\Models\Booking;
use App\Models\BookingCancellation;
use App\Models\Payment;
use App\Models\PaymentTransaction;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Tích hợp cổng VNPay (API v2.1.0) cho khoản cọc đặt phòng online.
 *
 * - createPaymentUrl(): tạo URL chuyển khách sang VNPay, mỗi lần gọi sinh một vnp_TxnRef mới.
 * - verify(): kiểm tra chữ ký vnp_SecureHash (HMAC-SHA512 bằng hash secret).
 * - handleResult(): xử lý kết quả, dùng chung cho Return URL (trình duyệt khách quay về) và IPN
 *   (VNPay gọi máy chủ-máy chủ). Xử lý lặp lại nhiều lần không tạo giao dịch trùng.
 */
class VnpayService
{
    public const RESULT_SUCCESS = '00';

    public const RESULT_NOT_FOUND = '01';

    public const RESULT_ALREADY_CONFIRMED = '02';

    public const RESULT_INVALID_AMOUNT = '04';

    public const RESULT_INVALID_SIGNATURE = '97';

    public const RESULT_UNKNOWN = '99';

    public function __construct(private BookingConfirmationMailer $mailer) {}

    public function createPaymentUrl(Payment $payment, string $ipAddress): string
    {
        $payment->loadMissing('booking');
        $booking = $payment->booking;
        $timezone = config('vnpay.timezone', 'Asia/Ho_Chi_Minh');

        $txnRef = $this->nextTxnRef($payment);
        $payment->update(['gateway_txn_ref' => $txnRef]);

        $params = [
            'vnp_Version' => config('vnpay.version', '2.1.0'),
            'vnp_Command' => 'pay',
            'vnp_TmnCode' => (string) config('vnpay.tmn_code'),
            'vnp_Amount' => $this->toGatewayAmount($payment->amount),
            'vnp_CurrCode' => 'VND',
            'vnp_TxnRef' => $txnRef,
            'vnp_OrderInfo' => 'Thanh toan coc don '.$booking->booking_code,
            'vnp_OrderType' => 'other',
            'vnp_Locale' => 'vn',
            'vnp_ReturnUrl' => config('vnpay.return_url') ?: route('vnpay.return'),
            'vnp_IpAddr' => $ipAddress,
            'vnp_CreateDate' => now()->setTimezone($timezone)->format('YmdHis'),
            'vnp_ExpireDate' => Carbon::parse($payment->deposit_deadline)->setTimezone($timezone)->format('YmdHis'),
        ];

        ksort($params);
        $query = $this->buildQuery($params);

        return config('vnpay.url').'?'.$query.'&vnp_SecureHash='.$this->sign($query);
    }

    public function verify(array $input): bool
    {
        $secureHash = (string) ($input['vnp_SecureHash'] ?? '');

        if ($secureHash === '' || blank(config('vnpay.hash_secret'))) {
            return false;
        }

        $data = collect($input)
            ->except(['vnp_SecureHash', 'vnp_SecureHashType'])
            ->filter(fn ($value, $key) => str_starts_with((string) $key, 'vnp_'))
            ->all();

        ksort($data);

        return hash_equals($this->sign($this->buildQuery($data)), strtolower($secureHash));
    }

    /**
     * @return array{code: string, message: string, paid: bool, payment: ?Payment, booking: ?Booking}
     */
    public function handleResult(array $input): array
    {
        if (! $this->verify($input)) {
            return $this->result(self::RESULT_INVALID_SIGNATURE, 'Chữ ký không hợp lệ. Giao dịch không được ghi nhận.');
        }

        $txnRef = (string) ($input['vnp_TxnRef'] ?? '');
        $success = ($input['vnp_ResponseCode'] ?? null) === '00' && ($input['vnp_TransactionStatus'] ?? null) === '00';

        try {
            $outcome = DB::transaction(function () use ($input, $txnRef, $success) {
                $payment = Payment::query()->where('gateway_txn_ref', $txnRef)->lockForUpdate()->first();

                if (! $payment) {
                    return $this->result(self::RESULT_NOT_FOUND, 'Không tìm thấy khoản thanh toán tương ứng.');
                }

                $booking = Booking::query()->whereKey($payment->booking_id)->lockForUpdate()->first();

                if ((int) ($input['vnp_Amount'] ?? 0) !== $this->toGatewayAmount($payment->amount)) {
                    return $this->result(self::RESULT_INVALID_AMOUNT, 'Số tiền thanh toán không khớp với khoản cọc.', $payment, $booking);
                }

                $transactionNo = (string) ($input['vnp_TransactionNo'] ?? '');
                $recorded = PaymentTransaction::query()
                    ->where('method', PaymentTransaction::METHOD_VNPAY)
                    ->where('reference_code', $transactionNo)
                    ->exists();

                if ($recorded || ($success && $payment->isPaid())) {
                    return $this->result(self::RESULT_ALREADY_CONFIRMED, 'Giao dịch đã được ghi nhận trước đó.', $payment, $booking, paid: $payment->isPaid());
                }

                if (! $success) {
                    return $this->result(self::RESULT_SUCCESS, 'Thanh toán không thành công (mã lỗi VNPay '
                        .($input['vnp_ResponseCode'] ?? '?').').', $payment, $booking);
                }

                $transaction = $payment->transactions()->create([
                    'transaction_code' => PaymentTransaction::generateCode(),
                    'booking_id' => $booking->id,
                    'amount' => $payment->amount,
                    'method' => PaymentTransaction::METHOD_VNPAY,
                    'reference_code' => $transactionNo,
                    'status' => PaymentTransaction::STATUS_SUCCESS,
                    'note' => 'Thanh toán cọc qua VNPay (mã tham chiếu '.$txnRef.', ngân hàng '.($input['vnp_BankCode'] ?? '?').').',
                    'gateway_response' => $input,
                    'recorded_by_user_id' => null,
                    'recorded_at' => now(),
                ]);

                $payment->update(['status' => PaymentStatus::Paid->value, 'paid_at' => now()]);

                if ($booking->hasStatus(BookingStatus::Cancelled)) {
                    // UC08: tiền về sau khi đơn đã tự hủy vì quá hạn -> không mở lại đơn, hoàn toàn bộ số tiền.
                    $cancellation = BookingCancellation::query()->where('booking_id', $booking->id)->lockForUpdate()->first();
                    $cancellation?->update([
                        'refund_amount' => round((float) $cancellation->refund_amount + (float) $transaction->amount, 2),
                        'refund_completed' => false,
                        'refund_completed_at' => null,
                    ]);

                    return $this->result(self::RESULT_SUCCESS, 'late', $payment, $booking, paid: true);
                }

                if ($booking->hasStatus(BookingStatus::AwaitingDeposit)) {
                    $booking->update(['status' => BookingStatus::Confirmed->value, 'confirmed_at' => now()]);
                }

                return $this->result(self::RESULT_SUCCESS, 'confirmed', $payment, $booking, paid: true);
            });
        } catch (\Throwable $exception) {
            Log::error('Xử lý kết quả VNPay thất bại.', ['txn_ref' => $txnRef, 'exception' => $exception]);

            return $this->result(self::RESULT_UNKNOWN, 'Lỗi hệ thống khi ghi nhận thanh toán.');
        }

        return $this->afterCommit($outcome);
    }

    /** Thông báo/email chỉ gửi sau khi giao dịch DB đã commit. */
    private function afterCommit(array $outcome): array
    {
        $booking = $outcome['booking'];
        $payment = $outcome['payment'];

        if ($outcome['message'] === 'confirmed') {
            $outcome['message'] = 'Thanh toán thành công. Đặt phòng đã được xác nhận.';

            notifyUser($booking->user, 'Đặt phòng đã được xác nhận', 'Đã nhận tiền cọc qua VNPay cho booking #'.$booking->booking_code
                .'. Phòng đã được giữ cho bạn.', 'success', [
                    'booking_id' => $booking->id,
                    'booking_code' => $booking->booking_code,
                    'url' => route('guest.bookings.show', $booking),
                ]);

            notifyRole(UserRole::staffValues(), 'Đơn mới cần xếp phòng', 'Booking #'.$booking->booking_code.' ('.$booking->roomTypeLabel().', '
                .$booking->check_in_date->format('d/m/Y').') đã thanh toán cọc qua VNPay, cần xếp phòng.', 'info', [
                    'booking_id' => $booking->id,
                    'booking_code' => $booking->booking_code,
                    'url' => route('host.bookings.show', $booking),
                ]);

            $this->mailer->send($booking->loadMissing(['user', 'room', 'roomType']), $payment);
        }

        if ($outcome['message'] === 'late') {
            $outcome['message'] = 'Khách sạn đã nhận tiền nhưng đơn đã bị hủy do quá hạn thanh toán. Toàn bộ số tiền sẽ được hoàn lại.';

            notifyUser($booking->user, 'Đơn đã hủy - tiền sẽ được hoàn', 'Khoản cọc của booking #'.$booking->booking_code
                .' đến sau khi đơn đã hủy do quá hạn. Khách sạn sẽ hoàn lại toàn bộ, vui lòng cung cấp tài khoản nhận tiền.', 'warning', [
                    'booking_id' => $booking->id,
                    'booking_code' => $booking->booking_code,
                    'url' => route('guest.bookings.show', $booking),
                ]);

            notifyRole(UserRole::staffValues(), 'Tiền cọc đến sau khi đơn đã hủy', 'Booking #'.$booking->booking_code
                .' nhận tiền VNPay sau khi tự hủy, cần hoàn '.number_format($payment->amount, 0, ',', '.').' VND.', 'warning', [
                    'booking_id' => $booking->id,
                    'booking_code' => $booking->booking_code,
                    'url' => route('host.refunds.show', $booking),
                ]);
        }

        return $outcome;
    }

    private function nextTxnRef(Payment $payment): string
    {
        $code = $payment->booking->booking_code;
        $attempt = 1;

        if ($payment->gateway_txn_ref && preg_match('/-(\d+)$/', $payment->gateway_txn_ref, $match)) {
            $attempt = (int) $match[1] + 1;
        }

        return $code.'-'.$attempt;
    }

    private function toGatewayAmount(float|string $amount): int
    {
        return (int) round((float) $amount * 100);
    }

    private function buildQuery(array $params): string
    {
        return collect($params)
            ->map(fn ($value, $key) => urlencode((string) $key).'='.urlencode((string) $value))
            ->implode('&');
    }

    private function sign(string $data): string
    {
        return hash_hmac('sha512', $data, (string) config('vnpay.hash_secret'));
    }

    private function result(string $code, string $message, ?Payment $payment = null, ?Booking $booking = null, bool $paid = false): array
    {
        return compact('code', 'message', 'paid', 'payment', 'booking');
    }
}

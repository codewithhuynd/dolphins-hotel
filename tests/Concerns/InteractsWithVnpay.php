<?php

namespace Tests\Concerns;

use App\Models\Booking;
use App\Models\Payment;

/**
 * Dựng dữ liệu VNPay gọi về (Return URL / IPN) có chữ ký hợp lệ theo hash secret giả trong phpunit.xml.
 */
trait InteractsWithVnpay
{
    protected function vnpaySign(array $params): array
    {
        unset($params['vnp_SecureHash'], $params['vnp_SecureHashType']);
        ksort($params);

        $query = collect($params)->map(fn ($value, $key) => urlencode($key).'='.urlencode((string) $value))->implode('&');
        $params['vnp_SecureHash'] = hash_hmac('sha512', $query, (string) config('vnpay.hash_secret'));

        return $params;
    }

    /** Kết quả VNPay cho một khoản cọc; mặc định là giao dịch thành công. */
    protected function vnpayResult(Payment $payment, array $overrides = []): array
    {
        $payment->refresh();

        return $this->vnpaySign(array_merge([
            'vnp_Amount' => (string) ((int) round($payment->amount * 100)),
            'vnp_BankCode' => 'NCB',
            'vnp_BankTranNo' => 'VNP'.$payment->id,
            'vnp_CardType' => 'ATM',
            'vnp_OrderInfo' => 'Thanh toan coc don '.$payment->booking->booking_code,
            'vnp_PayDate' => now()->format('YmdHis'),
            'vnp_ResponseCode' => '00',
            'vnp_TmnCode' => (string) config('vnpay.tmn_code'),
            'vnp_TransactionNo' => (string) (14000000 + $payment->id),
            'vnp_TransactionStatus' => '00',
            'vnp_TxnRef' => (string) $payment->gateway_txn_ref,
        ], $overrides));
    }

    /** Đơn online đang "Chờ đặt cọc" kèm khoản cọc còn hạn và đã có mã tham chiếu VNPay. */
    protected function awaitingDepositBooking(array $bookingAttributes = [], array $paymentAttributes = []): Booking
    {
        $booking = Booking::factory()->create(array_merge([
            'room_id' => null,
            'status' => 'awaiting_deposit',
            'deposit_amount' => 300000,
        ], $bookingAttributes));

        Payment::factory()->create(array_merge([
            'booking_id' => $booking->id,
            'amount' => $booking->deposit_amount,
            'status' => 'unpaid',
            'gateway_txn_ref' => $booking->booking_code.'-1',
            'deposit_deadline' => now()->addMinutes(15),
        ], $paymentAttributes));

        return $booking->fresh('depositPayment');
    }
}

<?php

namespace App\Services;

use App\Enums\BookingStatus;
use App\Enums\PaymentStatus;
use App\Exceptions\RefundRejectedException;
use App\Models\Booking;
use App\Models\BookingCancellation;
use App\Models\PaymentTransaction;
use App\Models\RefundTransaction;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class RefundService
{
    private static function money(float $value): string
    {
        return number_format($value, 0, ',', '.').' VND';
    }

    public function blockReason(Booking $booking, ?BookingCancellation $cancellation = null): ?string
    {
        $cancellation ??= $booking->cancellation;

        if (! $booking->hasStatus(BookingStatus::Cancelled)) {
            return 'Đặt phòng '.$booking->booking_code.' chưa bị hủy nên không thể xử lý hoàn tiền.';
        }

        if (! $cancellation || ((float) $cancellation->refund_amount <= 0 && (float) $cancellation->forfeited_amount <= 0)) {
            return 'Đặt phòng '.$booking->booking_code.' chưa phát sinh thanh toán nên không có khoản tiền cần hoàn.';
        }

        if ((float) $cancellation->refund_amount <= 0) {
            return 'Khách hàng không đủ điều kiện hoàn tiền: số tiền được hoàn là 0 VND (khách hủy muộn, khách sạn giữ lại '
                .self::money((float) $cancellation->forfeited_amount).' theo chính sách hủy).';
        }

        if ($cancellation->refund_completed || $cancellation->remainingRefund() <= 0) {
            return 'Đặt phòng '.$booking->booking_code.' đã được hoàn tiền đầy đủ.';
        }

        return null;
    }

    public function sources(Booking $booking): Collection
    {
        $transactions = $booking->transactions()
            ->where('status', PaymentTransaction::STATUS_SUCCESS)
            ->oldest('recorded_at')
            ->get()
            ->map(fn (PaymentTransaction $transaction) => [
                'key' => 'tx:'.$transaction->id,
                'label' => $transaction->transaction_code.' · '.$transaction->methodLabel()
                    .' · '.$transaction->recorded_at->format('d/m/Y H:i'),
                'amount' => (float) $transaction->amount,
                'refundable' => $transaction->refundableAmount(),
            ]);

        $pendingProofs = $booking->payments()
            ->where('status', PaymentStatus::Pending->value)
            ->whereDoesntHave('transactions')
            ->get()
            ->map(fn ($payment) => [
                'key' => 'payment:'.$payment->id,
                'label' => 'Minh chứng chuyển khoản '.$payment->transaction_code.' (chưa duyệt trước khi hủy)',
                'amount' => (float) $payment->deposit_amount,
                'refundable' => (float) $payment->deposit_amount,
            ]);

        return $transactions->concat($pendingProofs)
            ->filter(fn (array $source) => $source['refundable'] > 0)
            ->values();
    }

    public function record(Booking $booking, array $data, User $staff): RefundTransaction
    {
        return DB::transaction(function () use ($booking, $data, $staff) {
            $booking = Booking::query()->whereKey($booking->id)->lockForUpdate()->firstOrFail();
            $cancellation = BookingCancellation::query()->where('booking_id', $booking->id)->lockForUpdate()->first();

            if ($reason = $this->blockReason($booking, $cancellation)) {
                throw new RefundRejectedException($reason);
            }

            if (! $staff->isHost() && $cancellation->needsOwnerApproval()) {
                throw new RefundRejectedException('Khoản hoàn '.self::money((float) $cancellation->refund_amount)
                    .' vượt hạn mức lễ tân được xử lý ('.self::money((float) config('hotel.refund_approval_threshold')).'). '
                    .'Vui lòng chuyển chủ khách sạn xác nhận trước khi hoàn tiền.');
            }

            $amount = round((float) $data['amount'], 2);
            $remaining = $cancellation->remainingRefund();

            if ($amount > $remaining) {
                throw new RefundRejectedException('Số tiền hoàn không hợp lệ: theo chính sách hủy, khách chỉ còn được hoàn tối đa '
                    .self::money($remaining).'. Vui lòng kiểm tra lại.', 'amount');
            }

            $transaction = $this->resolveSource($booking, (string) $data['source'], $staff);

            if ($amount > $transaction->refundableAmount()) {
                throw new RefundRejectedException('Số tiền hoàn vượt quá phần chưa hoàn của giao dịch '.$transaction->transaction_code
                    .' (tối đa '.self::money($transaction->refundableAmount()).'). Vui lòng kiểm tra lại.', 'amount');
            }

            $banking = $data['method'] === PaymentTransaction::METHOD_BANKING;

            $refund = RefundTransaction::create([
                'refund_code' => RefundTransaction::generateCode(),
                'booking_cancellation_id' => $cancellation->id,
                'booking_id' => $booking->id,
                'payment_transaction_id' => $transaction->id,
                'amount' => $amount,
                'method' => $data['method'],
                'reference_code' => $banking ? ($data['reference_code'] ?? null) : null,
                'bank_name' => $banking ? $data['bank_name'] : null,
                'bank_account_number' => $banking ? $data['bank_account_number'] : null,
                'bank_account_name' => $banking ? $data['bank_account_name'] : null,
                'status' => RefundTransaction::STATUS_COMPLETED,
                'note' => $data['note'] ?? null,
                'idempotency_key' => $data['idempotency_key'],
                'refunded_by_user_id' => $staff->id,
                'refunded_at' => now(),
            ]);

            if ($transaction->refundableAmount() <= 0) {
                $transaction->update(['status' => PaymentTransaction::STATUS_REFUNDED]);

                $payment = $transaction->payment;

                if ($payment && ! $payment->transactions()->where('status', PaymentTransaction::STATUS_SUCCESS)->exists()) {
                    $payment->update(['status' => PaymentStatus::Refunded->value]);
                }
            }

            $updates = [];

            if ($banking && blank($cancellation->bank_account_number)) {
                $updates += [
                    'bank_name' => $data['bank_name'],
                    'bank_account_number' => $data['bank_account_number'],
                    'bank_account_name' => $data['bank_account_name'],
                    'refund_info_submitted_at' => now(),
                ];
            }

            if ($cancellation->remainingRefund() <= 0) {
                $updates += [
                    'refund_completed' => true,
                    'refund_completed_at' => now(),
                    'refund_transaction_code' => $refund->reference_code ?? $refund->refund_code,
                ];
            }

            if ($updates) {
                $cancellation->update($updates);
            }

            return $refund;
        });
    }

    private function resolveSource(Booking $booking, string $source, User $staff): PaymentTransaction
    {
        [$type, $id] = array_pad(explode(':', $source, 2), 2, null);

        if ($type === 'tx') {
            $transaction = $booking->transactions()
                ->whereKey((int) $id)
                ->where('status', PaymentTransaction::STATUS_SUCCESS)
                ->lockForUpdate()
                ->first();

            if ($transaction) {
                return $transaction;
            }
        }

        if ($type === 'payment') {
            $payment = $booking->payments()
                ->whereKey((int) $id)
                ->where('status', PaymentStatus::Pending->value)
                ->whereDoesntHave('transactions')
                ->lockForUpdate()
                ->first();

            if ($payment) {
                $payment->forceFill(['status' => PaymentStatus::Paid->value, 'paid_at' => $payment->paid_at ?? now()])
                    ->saveQuietly();

                return $payment->transactions()->create([
                    'transaction_code' => PaymentTransaction::generateCode(),
                    'booking_id' => $booking->id,
                    'amount' => $payment->deposit_amount,
                    'method' => PaymentTransaction::METHOD_BANKING,
                    'status' => PaymentTransaction::STATUS_SUCCESS,
                    'note' => 'Ghi nhận khoản chuyển khoản theo minh chứng '.$payment->transaction_code.' khi xử lý hoàn tiền.',
                    'recorded_by_user_id' => $staff->id,
                    'recorded_at' => now(),
                ]);
            }
        }

        throw new RefundRejectedException('Giao dịch thanh toán đã chọn không thuộc đặt phòng này hoặc đã được hoàn tiền. Vui lòng chọn lại.', 'source');
    }
}

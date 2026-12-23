<?php

namespace App\Services;

use App\Enums\BookingStatus;
use App\Enums\PaymentStatus;
use App\Exceptions\PaymentRejectedException;
use App\Models\Booking;
use App\Models\Payment;
use App\Models\PaymentTransaction;
use Illuminate\Support\Facades\DB;

class PaymentRecordingService
{
    public function record(Booking $booking, array $data, ?int $staffId): PaymentTransaction
    {
        return DB::transaction(function () use ($booking, $data, $staffId) {
            $existing = PaymentTransaction::where('idempotency_key', $data['idempotency_key'])->first();

            if ($existing) {
                return $existing;
            }

            $booking = Booking::query()->whereKey($booking->id)->lockForUpdate()->firstOrFail();

            if ($reason = $booking->paymentBlockReason()) {
                throw new PaymentRejectedException($reason);
            }

            $amount = round((float) $data['amount'], 2);
            $remaining = $booking->remainingToPay();

            if ($amount <= 0 || $amount > $remaining) {
                throw new PaymentRejectedException('Số tiền thanh toán phải lớn hơn 0 và không vượt quá số tiền còn lại ('
                    .number_format($remaining, 0, ',', '.').' VND).');
            }

            $transaction = $booking->transactions()->create([
                'transaction_code' => PaymentTransaction::generateCode(),
                'payment_id' => $this->currentObligation($booking)?->id,
                'amount' => $amount,
                'method' => $data['method'],
                'reference_code' => $data['reference_code'] ?? null,
                'status' => PaymentTransaction::STATUS_SUCCESS,
                'note' => $data['note'] ?? null,
                'idempotency_key' => $data['idempotency_key'],
                'recorded_by_user_id' => $staffId,
                'recorded_at' => now(),
            ]);

            $this->applyToBooking($booking);

            return $transaction;
        });
    }

    private function currentObligation(Booking $booking): ?Payment
    {
        return $booking->depositPayment()->first();
    }

    /** Thu đủ tiền cọc tại quầy -> khoản cọc "đã thanh toán", đơn chờ cọc chuyển sang "Đã xác nhận". */
    private function applyToBooking(Booking $booking): void
    {
        if ($booking->paidAmount() < (float) $booking->deposit_amount) {
            return;
        }

        $deposit = $booking->depositPayment()->first();

        if ($deposit && ! $deposit->isPaid()) {
            $deposit->update([
                'status' => PaymentStatus::Paid->value,
                'paid_at' => now(),
            ]);
        }

        if ($booking->hasStatus(BookingStatus::AwaitingDeposit)) {
            $booking->update([
                'status' => BookingStatus::Confirmed->value,
                'confirmed_at' => $booking->confirmed_at ?? now(),
            ]);
        }
    }
}

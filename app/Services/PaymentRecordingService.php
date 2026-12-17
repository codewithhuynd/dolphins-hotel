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

            $this->applyToBooking($booking, $data['method']);

            return $transaction;
        });
    }

    private function currentObligation(Booking $booking): ?Payment
    {
        return match ($booking->status) {
            BookingStatus::AwaitingDeposit->value => $booking->depositPayment()->first(),
            BookingStatus::CheckedOut->value => $booking->finalPayment()->first(),
            default => null,
        };
    }

    private function applyToBooking(Booking $booking, string $method): void
    {
        $paid = $booking->paidAmount();
        $paymentMethod = $method === PaymentTransaction::METHOD_CASH ? 'cash' : 'banking';

        if ($booking->hasStatus(BookingStatus::AwaitingDeposit) && $paid >= (float) $booking->deposit_amount) {
            $booking->depositPayment()->first()?->update([
                'status' => PaymentStatus::Paid->value,
                'paid_at' => now(),
                'payment_method' => $paymentMethod,
            ]);

            $booking->update(['status' => BookingStatus::Confirmed->value]);
        }

        if ($booking->hasStatus(BookingStatus::CheckedOut) && $paid >= $booking->grandTotal()) {
            $booking->finalPayment()->first()?->update([
                'status' => PaymentStatus::Paid->value,
                'paid_at' => now(),
                'payment_method' => $paymentMethod,
            ]);

            $booking->update(['status' => BookingStatus::Completed->value]);
        }
    }
}

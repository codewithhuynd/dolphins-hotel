<?php

namespace App\Services;

use App\Enums\BookingStatus;
use App\Enums\PaymentStatus;
use App\Exceptions\CancellationRejectedException;
use App\Models\Booking;
use App\Models\BookingCancellation;
use Illuminate\Support\Facades\DB;

class BookingCancellationService
{
    public function cancel(Booking $booking, bool $byHotel, ?int $userId, string $reason, ?array $bank = null, bool $system = false): BookingCancellation
    {
        return DB::transaction(function () use ($booking, $byHotel, $userId, $reason, $bank, $system) {
            $booking = Booking::query()->whereKey($booking->id)->lockForUpdate()->firstOrFail();

            if ($blockReason = $booking->cancellationBlockReason()) {
                throw new CancellationRejectedException($blockReason);
            }

            $settlement = $booking->cancellationSettlement($byHotel);
            $hasBank = filled($bank['bank_account_number'] ?? null);

            if (! $system && ! $byHotel && $settlement['refund'] > 0 && ! $hasBank) {
                throw new CancellationRejectedException('Vui lòng nhập thông tin tài khoản để nhận hoàn tiền.');
            }

            $cancellation = BookingCancellation::create([
                'booking_id' => $booking->id,
                'cancelled_by_user_id' => $userId,
                'cancelled_by_type' => match (true) {
                    $system => BookingCancellation::BY_SYSTEM,
                    $byHotel => BookingCancellation::BY_HOST,
                    default => BookingCancellation::BY_GUEST,
                },
                'reason' => $settlement['forfeited'] > 0
                    ? $reason.' [Huỷ muộn: không hoàn cọc theo chính sách]'
                    : $reason,
                'refund_amount' => $settlement['refund'],
                'forfeited_amount' => $settlement['forfeited'],
                'bank_name' => $hasBank ? $bank['bank_name'] : null,
                'bank_account_number' => $hasBank ? $bank['bank_account_number'] : null,
                'bank_account_name' => $hasBank ? $bank['bank_account_name'] : null,
                'refund_info_submitted_at' => $hasBank ? now() : null,
                'refund_completed' => $settlement['refund'] <= 0,
                'cancelled_at' => now(),
            ]);

            $booking->update(['status' => BookingStatus::Cancelled->value]);

            $booking->payments()
                ->whereIn('status', [PaymentStatus::Unpaid->value, PaymentStatus::PendingCash->value])
                ->update(['status' => PaymentStatus::Expired->value]);

            return $cancellation;
        });
    }
}

<?php

namespace App\Services;

use App\Enums\BookingStatus;
use App\Enums\UserRole;
use App\Models\Booking;
use Illuminate\Support\Facades\Cache;

class BookingExpiryService
{
    public function __construct(private BookingCancellationService $cancellations) {}

    public function expireStalePending(): int
    {
        $hours = (int) config('hotel.pending_expire_hours', 48);

        $bookings = Booking::query()
            ->where('status', BookingStatus::Pending->value)
            ->where(function ($query) use ($hours) {
                $query->where('booked_at', '<=', now()->subHours($hours))
                    ->orWhereDate('check_in_date', '<', today());
            })
            ->with('user')
            ->get();

        foreach ($bookings as $booking) {
            $this->cancellations->cancel(
                $booking,
                byHotel: true,
                userId: null,
                reason: 'Hệ thống tự hủy: khách sạn chưa xác nhận yêu cầu kịp thời.',
                system: true,
            );

            notifyUser($booking->user, 'Booking đã tự động huỷ', 'Booking #'.$booking->booking_code.' chưa được khách sạn xác nhận kịp thời nên đã tự động huỷ. Bạn có thể đặt lại phòng khác.', 'warning', [
                'booking_id' => $booking->id,
                'booking_code' => $booking->booking_code,
            ]);
        }

        return $bookings->count();
    }

    public function markNoShows(): int
    {
        $bookings = Booking::query()
            ->where('status', BookingStatus::Confirmed->value)
            ->whereDate('check_out_date', '<', today())
            ->with('user')
            ->get();

        foreach ($bookings as $booking) {
            $cancellation = $this->cancellations->cancel(
                $booking,
                byHotel: false,
                userId: null,
                reason: 'Hệ thống tự hủy: khách không đến nhận phòng (no-show).',
                system: true,
            );

            $money = fn (float $value) => number_format($value, 0, ',', '.').' VND';
            $refund = (float) $cancellation->refund_amount;
            $kept = (float) $cancellation->forfeited_amount;

            notifyUser($booking->user, 'Booking bị huỷ do không nhận phòng', 'Bạn không nhận phòng cho booking #'.$booking->booking_code.' trong thời gian lưu trú nên booking đã bị huỷ.'
                .($kept > 0 ? ' Khách sạn giữ lại '.$money($kept).' tiền cọc theo chính sách.' : '')
                .($refund > 0 ? ' Phần còn lại '.$money($refund).' sẽ được hoàn, vui lòng cung cấp tài khoản nhận tiền.' : ''), 'warning', [
                    'booking_id' => $booking->id,
                    'booking_code' => $booking->booking_code,
                    'url' => route('guest.bookings.show', $booking),
                ]);

            notifyRole(UserRole::staffValues(), 'Khách không đến (no-show)', 'Booking #'.$booking->booking_code.' đã quá ngày trả phòng mà khách chưa check-in, hệ thống đã tự huỷ.'
                .($refund > 0 ? ' Cần hoàn '.$money($refund).' phần khách trả dư so với tiền cọc.' : ''), 'warning', [
                    'booking_id' => $booking->id,
                    'booking_code' => $booking->booking_code,
                    'url' => $refund > 0 ? route('host.refunds.show', $booking) : route('host.bookings.show', $booking),
                ]);
        }

        return $bookings->count();
    }

    public function run(): array
    {
        return [
            'pending' => $this->expireStalePending(),
            'no_show' => $this->markNoShows(),
        ];
    }

    public function runThrottled(): void
    {
        if (Cache::add('bookings:expiry-ran', true, now()->addMinutes(5))) {
            $this->run();
        }
    }
}

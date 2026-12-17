<?php

namespace App\Services;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\PaymentTransaction;
use App\Models\RefundTransaction;
use App\Models\Room;
use Carbon\Carbon;

class StatisticsService
{
    public function forPeriod(Carbon $start, Carbon $end): array
    {
        $periodStart = $start->copy()->startOfDay();
        $periodEnd = $end->copy()->endOfDay();
        $exclusiveEnd = $periodEnd->copy()->startOfDay()->addDay();
        $monthlyRevenue = [];
        $cursor = $periodStart->copy()->startOfMonth();

        while ($cursor->lte($periodEnd)) {
            $monthlyRevenue[$cursor->format('Y-m')] = 0.0;
            $cursor->addMonth();
        }

        $collected = PaymentTransaction::query()
            ->whereIn('status', [PaymentTransaction::STATUS_SUCCESS, PaymentTransaction::STATUS_REFUNDED])
            ->whereBetween('recorded_at', [$periodStart, $periodEnd])
            ->get(['amount', 'recorded_at']);

        foreach ($collected as $transaction) {
            $monthlyRevenue[$transaction->recorded_at->format('Y-m')] += (float) $transaction->amount;
        }

        $refunds = RefundTransaction::query()
            ->whereBetween('refunded_at', [$periodStart, $periodEnd])
            ->get(['amount', 'refunded_at']);

        foreach ($refunds as $refund) {
            $monthlyRevenue[$refund->refunded_at->format('Y-m')] -= (float) $refund->amount;
        }

        $refundTotal = (float) $refunds->sum('amount');

        $bookings = Booking::query()
            ->whereBetween('booked_at', [$periodStart, $periodEnd]);
        $periodBookings = (clone $bookings)->with('room')->get();
        $occupancyBookings = Booking::query()
            ->whereIn('status', BookingStatus::occupyingValues())
            ->overlapping($periodStart->toDateString(), $exclusiveEnd->toDateString())
            ->with('room')
            ->get();

        $daysInPeriod = $periodStart->diffInDays($exclusiveEnd);
        $roomCount = Room::query()->count();
        $bookedNights = 0;

        foreach ($occupancyBookings as $booking) {
            $checkIn = Carbon::parse($booking->check_in_date)->max($periodStart);
            $checkOut = Carbon::parse($booking->check_out_date)->min($exclusiveEnd);
            $bookedNights += max(0, $checkIn->diffInDays($checkOut));
        }

        $topRooms = $periodBookings->groupBy('room_id')
            ->map(fn ($items) => ['room' => $items->first()->room, 'count' => $items->count()])
            ->sortByDesc('count')
            ->take(5)
            ->values();

        $statusCounts = (clone $bookings)->selectRaw('status, COUNT(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status');

        return [
            'totalRevenue' => array_sum($monthlyRevenue),
            'bookingCount' => (clone $bookings)->count(),
            'cancelledCount' => (clone $bookings)->where('status', BookingStatus::Cancelled->value)->count(),
            'collectedTotal' => (float) $collected->sum('amount'),
            'refundTotal' => $refundTotal,
            'monthlyRevenue' => $monthlyRevenue,
            'statusCounts' => $statusCounts,
            'occupancyRate' => $roomCount && $daysInPeriod
                ? round($bookedNights / ($roomCount * $daysInPeriod) * 100, 2)
                : 0.0,
            'topRooms' => $topRooms,
        ];
    }
}

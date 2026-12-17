<?php

namespace App\Http\Controllers;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\HotelSetting;
use App\Models\PaymentTransaction;
use Illuminate\Support\Facades\Auth;

class InvoiceController extends Controller
{
    public function staff(Booking $booking)
    {
        return $this->render($booking, backUrl: route('host.bookings.show', $booking));
    }

    public function guest(Booking $booking)
    {
        abort_if($booking->user_id !== Auth::id(), 403, 'Bạn không có quyền xem hoá đơn này.');

        return $this->render($booking, backUrl: route('guest.bookings.show', $booking));
    }

    private function render(Booking $booking, string $backUrl)
    {
        if (! $booking->hasStatus(BookingStatus::CheckedIn, BookingStatus::CheckedOut, BookingStatus::Completed)) {
            return redirect($backUrl)->with('error', 'Hoá đơn chỉ có sau khi khách đã nhận phòng.');
        }

        $booking->load([
            'room' => fn ($query) => $query->withTrashed(),
            'user',
            'charges',
            'checkedOutBy',
            'transactions' => fn ($query) => $query
                ->whereIn('status', [PaymentTransaction::STATUS_SUCCESS, PaymentTransaction::STATUS_REFUNDED])
                ->oldest('recorded_at'),
        ]);

        return view('invoices.show', [
            'booking' => $booking,
            'setting' => HotelSetting::current(),
            'paid' => $booking->paidAmount(),
            'remaining' => $booking->remainingToPay(),
            'isDraft' => $booking->hasStatus(BookingStatus::CheckedIn),
            'backUrl' => $backUrl,
        ]);
    }
}

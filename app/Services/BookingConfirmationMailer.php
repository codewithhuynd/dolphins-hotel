<?php

namespace App\Services;

use App\Mail\BookingConfirmedMail;
use App\Models\Booking;
use App\Models\Payment;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class BookingConfirmationMailer
{
    public function send(Booking $booking, Payment $deposit): bool
    {
        $email = $booking->user?->email ?? $booking->contact_email;

        if (blank($email)) {
            return false;
        }

        try {
            Mail::to($email)->send(new BookingConfirmedMail($booking, $deposit));

            return true;
        } catch (\Throwable $exception) {
            Log::warning('Không gửi được email xác nhận đặt phòng.', ['booking_id' => $booking->id, 'exception' => $exception]);

            return false;
        }
    }
}

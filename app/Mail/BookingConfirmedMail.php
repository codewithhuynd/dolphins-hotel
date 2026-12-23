<?php

namespace App\Mail;

use App\Models\Booking;
use App\Models\Payment;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class BookingConfirmedMail extends Mailable
{
    public function __construct(
        public Booking $booking,
        public Payment $deposit,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: $this->deposit->isPaid()
                ? 'Đặt phòng '.$this->booking->booking_code.' đã được xác nhận - đã nhận tiền cọc'
                : 'Đặt phòng '.$this->booking->booking_code.' đã được xác nhận - vui lòng đặt cọc',
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.booking-confirmed',
            with: [
                'guestName' => $this->booking->customerName(),
                'bookingCode' => $this->booking->booking_code,
                'roomName' => $this->booking->roomTypeLabel().($this->booking->room ? ' · Phòng '.$this->booking->room->room_code : ''),
                'checkIn' => $this->booking->check_in_date->format('d/m/Y'),
                'checkOut' => $this->booking->check_out_date->format('d/m/Y'),
                'guestCount' => $this->booking->guest_count,
                'totalPrice' => number_format((float) $this->booking->total_price, 0, ',', '.').' VND',
                'depositAmount' => number_format((float) $this->deposit->amount, 0, ',', '.').' VND',
                'deadline' => $this->deposit->deposit_deadline?->format('H:i d/m/Y'),
                'depositPaid' => $this->deposit->isPaid(),
                'remainingAmount' => number_format($this->booking->remainingToPay(), 0, ',', '.').' VND',
                'lookupUrl' => route('booking-lookup.show', ['code' => $this->booking->booking_code]),
                'paymentUrl' => $this->booking->user_id ? route('guest.bookings.show', $this->booking) : null,
                'hotelName' => \App\Models\HotelSetting::current()->displayName(),
                'checkInTime' => \App\Models\HotelSetting::current()->checkInTimeLabel(),
                'checkOutTime' => \App\Models\HotelSetting::current()->checkOutTimeLabel(),
            ],
        );
    }
}

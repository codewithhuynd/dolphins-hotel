<?php

namespace App\Mail;

use App\Models\BookingCancellation;
use App\Models\RefundTransaction;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class RefundCompletedMail extends Mailable
{
    public function __construct(public BookingCancellation $cancellation, public RefundTransaction $refund) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Xác nhận hoàn tiền - '.\App\Models\HotelSetting::current()->displayName(),
        );
    }

    public function content(): Content
    {
        $booking = $this->cancellation->booking()->with(['user', 'room'])->first();
        $money = fn (float $value) => number_format($value, 0, ',', '.').' VND';

        return new Content(
            view: 'emails.refund-completed',
            with: [
                'guestName' => $booking?->customerName() ?? 'Khách hàng',
                'bookingCode' => $booking?->booking_code ?? '—',
                'roomName' => $booking ? $booking->roomTypeLabel().($booking->room ? ' · Phòng '.$booking->room->room_code : '') : 'Phòng',
                'refundAmount' => $money((float) $this->refund->amount),
                'methodLabel' => $this->refund->methodLabel(),
                'isBanking' => filled($this->refund->bank_account_number),
                'bankName' => $this->refund->bank_name ?? '—',
                'bankAccountNumber' => $this->refund->bank_account_number ?? '—',
                'bankAccountName' => $this->refund->bank_account_name ?? '—',
                'transactionCode' => $this->refund->reference_code ?? $this->refund->refund_code,
                'completedAt' => $this->refund->refunded_at->format('d/m/Y H:i'),
                'remainingRefund' => $this->cancellation->remainingRefund() > 0 ? $money($this->cancellation->remainingRefund()) : null,
                'hotelName' => \App\Models\HotelSetting::current()->displayName(),
            ],
        );
    }
}

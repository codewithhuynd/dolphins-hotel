<?php

namespace App\Services;

use App\Enums\BookingStatus;
use App\Enums\PaymentStatus;
use App\Enums\UserRole;
use App\Models\Payment;
use Illuminate\Support\Facades\DB;

class DepositPaymentService
{
    public function __construct(private BookingCancellationService $cancellations) {}

    public function expireOverduePayments(): int
    {
        $payments = Payment::query()
            ->deposit()
            ->whereIn('status', [PaymentStatus::Unpaid->value, PaymentStatus::PendingCash->value])
            ->whereNotNull('deposit_deadline')
            ->where('deposit_deadline', '<=', now())
            ->with('booking')
            ->get();

        $count = 0;

        foreach ($payments as $payment) {
            $booking = $payment->booking;

            if ($booking?->hasStatus(BookingStatus::Pending, BookingStatus::AwaitingDeposit)) {
                $cancellation = $this->cancellations->cancel(
                    $booking,
                    byHotel: true,
                    userId: null,
                    reason: 'Hệ thống tự hủy: quá hạn đặt cọc ('.$payment->deposit_deadline->format('H:i d/m/Y').').',
                    system: true,
                );

                $refund = (float) $cancellation->refund_amount;
                $refundText = number_format($refund, 0, ',', '.').' VND';

                notifyUser($booking->user, 'Đặt phòng bị hủy do quá hạn đặt cọc', 'Booking #'.$booking->booking_code
                    .' đã tự động hủy vì chưa nhận đủ tiền cọc trước hạn.'
                    .($refund > 0 ? ' Khách sạn sẽ hoàn lại '.$refundText.' bạn đã thanh toán, vui lòng cung cấp tài khoản nhận tiền.' : ''), 'warning', [
                        'booking_id' => $booking->id,
                        'booking_code' => $booking->booking_code,
                        'url' => route('guest.bookings.show', $booking),
                    ]);

                if ($refund > 0) {
                    notifyRole(UserRole::staffValues(), 'Phiếu quá hạn cọc cần hoàn tiền', 'Booking #'.$booking->booking_code
                        .' tự hủy do quá hạn cọc, khách đã trả '.$refundText.' cần hoàn lại.', 'warning', [
                            'booking_id' => $booking->id,
                            'booking_code' => $booking->booking_code,
                            'url' => route('host.refunds.show', $booking),
                        ]);
                }
            } else {
                DB::transaction(fn () => $payment->update(['status' => PaymentStatus::Expired->value]));
            }

            $count++;
        }

        return $count;
    }
}

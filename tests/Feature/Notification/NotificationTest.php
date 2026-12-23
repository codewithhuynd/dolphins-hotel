<?php

namespace Tests\Feature\Notification;

use App\Models\Booking;
use App\Models\User;
use App\Notifications\SystemNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\InteractsWithVnpay;
use Tests\TestCase;

class NotificationTest extends TestCase
{
    use InteractsWithVnpay;
    use RefreshDatabase;

    public function test_guest_notification_uses_guest_booking_detail_link(): void
    {
        Notification::fake();

        $user = new class
        {
            use Notifiable;

            public int $id = 1;

            public string $role = 'guest';

            public function getKey(): int
            {
                return $this->id;
            }
        };

        notifyUser($user, 'Booking mới', 'Có booking cần xử lý', 'info', [
            'booking_id' => 42,
        ]);

        Notification::assertSentTo($user, SystemNotification::class, function (SystemNotification $notification) {
            return $notification->data['url'] === route('guest.bookings.show', ['booking' => 42]);
        });
    }

    public function test_host_notification_uses_host_detail_link(): void
    {
        Notification::fake();

        $user = new class
        {
            use Notifiable;

            public int $id = 2;

            public string $role = 'host';

            public function getKey(): int
            {
                return $this->id;
            }
        };

        notifyUser($user, 'Thanh toán mới', 'Có payment cần xác nhận', 'info', [
            'payment_id' => 18,
        ]);

        Notification::assertSentTo($user, SystemNotification::class, function (SystemNotification $notification) {
            return $notification->data['url'] === route('host.payments.show', 18);
        });
    }

    public function test_guest_notification_links_point_to_guest_pages(): void
    {
        Notification::fake();

        // Luồng mới: không còn nhân viên bấm xác nhận; đơn được xác nhận khi VNPay báo đã thanh toán cọc.
        $booking = $this->awaitingDepositBooking();

        $this->get(route('vnpay.ipn', $this->vnpayResult($booking->depositPayment)))->assertJson(['RspCode' => '00']);

        Notification::assertSentTo($booking->user, SystemNotification::class, function (SystemNotification $notification) use ($booking) {
            return $notification->data['url'] === route('guest.bookings.show', ['booking' => $booking->id]);
        });
    }
}

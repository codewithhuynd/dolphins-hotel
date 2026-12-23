<?php

namespace Tests\Feature\Payment;

use App\Models\Booking;
use App\Models\Payment;
use App\Models\Room;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DepositExpireTest extends TestCase
{
    use RefreshDatabase;

    public function test_overdue_deposit_payment_cancels_booking(): void
    {
        $booking = $this->createBooking('awaiting_deposit', now()->subMinute());

        $this->artisan('payments:expire-deposits')->assertSuccessful();

        $this->assertSame('cancelled', $booking->fresh()->status);
        $this->assertSame('expired', $booking->depositPayment->fresh()->status);
    }

    public function test_deposit_payment_before_deadline_keeps_booking_unchanged(): void
    {
        $booking = $this->createBooking('awaiting_deposit', now()->addMinute());

        $this->artisan('payments:expire-deposits')->assertSuccessful();

        $this->assertSame('awaiting_deposit', $booking->fresh()->status);
        $this->assertSame('unpaid', $booking->depositPayment->fresh()->status);
    }

    private function createBooking(string $status, $deadline): Booking
    {
        $user = User::factory()->create(['role' => 'guest']);
        $room = Room::factory()->create([
            'room_code' => 'R-'.uniqid(),
            'room_name' => 'Phòng thử nghiệm',
            'description' => 'Phòng dùng trong kiểm thử',
            'price' => 500000,
            'capacity' => 2,
            'status' => 'available',
        ]);

        $booking = Booking::create([
            'booking_code' => 'BK-'.uniqid(),
            'user_id' => $user->id,
            'room_id' => $room->id,
            'check_in_date' => now()->addDay()->toDateString(),
            'check_out_date' => now()->addDays(2)->toDateString(),
            'guest_count' => 1,
            'contact_name' => 'Khách kiểm thử',
            'contact_phone' => '0900000000',
            'contact_email' => 'guest@example.com',
            'room_price' => 500000,
            'total_price' => 500000,
            'deposit_amount' => 150000,
            'status' => $status,
            'booked_at' => now(),
        ]);

        Payment::create([
            'booking_id' => $booking->id,
            'amount' => 150000,
            'status' => 'unpaid',
            'deposit_deadline' => $deadline,
        ]);

        return $booking;
    }

    /**
     * Thay cho test "minh chứng chuyển khoản đã gửi thì không tự hủy": luồng mới không còn gửi minh chứng.
     * Đơn tại quầy chưa nộp cọc cũng tự hủy khi quá hạn lễ tân đã chọn (24/48/72/168 giờ).
     */
    public function test_overdue_walk_in_deposit_is_auto_cancelled(): void
    {
        $booking = Booking::factory()->create(['status' => 'awaiting_deposit', 'source' => Booking::SOURCE_WALK_IN, 'assigned_at' => now()]);
        $payment = Payment::factory()->create([
            'booking_id' => $booking->id,
            'status' => 'unpaid',
            'deposit_deadline' => now()->subHour(),
        ]);

        $this->artisan('payments:expire-deposits')->assertSuccessful();

        $this->assertSame('cancelled', $booking->fresh()->status);
        $this->assertSame('expired', $payment->fresh()->status);
    }
}

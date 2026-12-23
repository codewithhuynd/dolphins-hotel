<?php

namespace Tests\Feature\System;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\PaymentMethod;
use App\Models\Review;
use App\Models\Room;
use App\Models\User;
use Database\Seeders\DemoDataSeeder;
use Database\Seeders\RoomSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DemoDataSeederTest extends TestCase
{
    use RefreshDatabase;

    private function prepare(): User
    {
        Mail::fake();
        Storage::fake('local');
        $this->seed(RoomSeeder::class);
        User::factory()->create(['role' => 'receptionist', 'email' => 'letan@hotel.test']);

        return User::factory()->create(['role' => 'guest', 'email' => 'khach@hotel.test']);
    }

    public function test_it_creates_bookings_ready_for_every_demo_step(): void
    {
        $guest = $this->prepare();
        $this->seed(DemoDataSeeder::class);

        foreach ([BookingStatus::AwaitingDeposit, BookingStatus::Confirmed, BookingStatus::CheckedIn, BookingStatus::Completed, BookingStatus::Cancelled] as $status) {
            $this->assertTrue(Booking::where('status', $status->value)->exists(), $status->value);
        }

        $confirmed = Booking::where('status', 'confirmed')->get();
        $this->assertTrue($confirmed->contains(fn (Booking $booking) => $booking->checkInProblems() === []));
        $this->assertTrue($confirmed->contains(fn (Booking $booking) => $booking->assigned_at === null));
        $this->assertTrue(Booking::where('status', 'checked_in')->get()->contains(fn (Booking $booking) => $booking->remainingToPay() <= 0));

        // Luồng mới: đơn chờ cọc có khoản cọc chưa thanh toán; đơn online đã xác nhận có giao dịch VNPay; có đơn hệ thống tự hủy vì quá hạn.
        $this->assertTrue(Booking::where('status', 'awaiting_deposit')->get()->every(fn (Booking $booking) => $booking->depositPayment?->isHoldValid()));
        $this->assertTrue(Booking::where('status', 'confirmed')->where('source', 'online')->get()
            ->every(fn (Booking $booking) => $booking->transactions()->where('method', 'vnpay')->exists()));
        $this->assertTrue(Booking::where('status', 'confirmed')->whereNull('room_id')->exists(), 'Cần có đơn đã xác nhận nhưng chưa xếp phòng.');
        $this->assertTrue(Booking::where('status', 'cancelled')->whereHas('cancellation', fn ($query) => $query->where('cancelled_by_type', 'system'))->exists());
        $this->assertTrue(Booking::where('status', 'checked_in')->get()->every(fn (Booking $booking) => $booking->stayGuests()->count() === $booking->guest_count));
        // Giai đoạn 4: có một đơn đang lưu trú đã được đổi phòng (UC12) để minh họa lịch sử và phiếu đổi phòng.
        $this->assertTrue(\App\Models\RoomAssignment::where('action', 'transfer')->whereHas('booking', fn ($query) => $query->where('status', 'checked_in'))->exists());
        $this->assertTrue(Booking::where('status', 'completed')->get()->every(fn (Booking $booking) => $booking->remainingToPay() <= 0));

        $this->assertTrue($guest->bookings()->exists());
        $this->assertTrue(PaymentMethod::where('is_active', true)->exists());
        $this->assertTrue(Review::exists());
        Mail::assertNothingOutgoing();
    }

    public function test_running_again_refreshes_only_demo_bookings(): void
    {
        $guest = $this->prepare();
        $room = Room::where('room_code', 'D402')->firstOrFail();
        $real = Booking::create([
            'booking_code' => 'BK-THAT0001', 'user_id' => $guest->id, 'room_id' => $room->id, 'room_type_id' => $room->room_type_id,
            'check_in_date' => today()->addDays(9)->toDateString(), 'check_out_date' => today()->addDays(12)->toDateString(),
            'guest_count' => 2, 'contact_name' => 'Khách thật', 'contact_phone' => '0900000099',
            'room_price' => 1800000, 'total_price' => 5400000, 'deposit_amount' => 1620000,
            'status' => 'confirmed', 'booked_at' => now(),
        ]);

        $this->seed(DemoDataSeeder::class);
        $before = [Booking::count(), PaymentMethod::count(), User::count(), Room::where('status', 'occupied')->count()];

        $this->seed(DemoDataSeeder::class);

        $this->assertSame($before, [Booking::count(), PaymentMethod::count(), User::count(), Room::where('status', 'occupied')->count()]);
        $this->assertSame('confirmed', $real->fresh()->status);

        $this->assertSame(1, $room->bookings()->overlapping($real->check_in_date->toDateString(), $real->check_out_date->toDateString())->count());
    }
}

<?php

namespace Tests\Feature\Booking;

use App\Models\Booking;
use App\Models\Payment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BookingExpiryTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Trạng thái "Chờ xác nhận" đã bỏ: đơn online giữ chỗ tối đa N phút chờ VNPay rồi tự hủy (payments:expire-deposits).
     * Lệnh bookings:expire chỉ còn xử lý no-show, không được đụng tới đơn đang chờ đặt cọc.
     */
    public function test_bookings_expire_leaves_holds_to_the_deposit_expiry_job(): void
    {
        $holding = Booking::factory()->create(['status' => 'awaiting_deposit', 'booked_at' => now()->subHours(49)]);
        Payment::factory()->create(['booking_id' => $holding->id, 'deposit_deadline' => now()->addMinutes(5)]);

        $this->artisan('bookings:expire')->assertSuccessful();
        $this->assertSame('awaiting_deposit', $holding->fresh()->status);

        $this->travel(6)->minutes();
        $this->artisan('payments:expire-deposits')->assertSuccessful();
        $this->assertSame('cancelled', $holding->fresh()->status);
    }

    public function test_confirmed_booking_past_checkout_is_marked_no_show(): void
    {
        $noShow = Booking::factory()->create([
            'status' => 'confirmed',
            'check_in_date' => today()->subDays(3)->toDateString(),
            'check_out_date' => today()->subDay()->toDateString(),
        ]);
        $deposit = Payment::factory()->create(['booking_id' => $noShow->id, 'status' => 'paid']);
        $upcoming = Booking::factory()->create(['status' => 'confirmed']);

        $this->artisan('bookings:expire')->assertSuccessful();

        $this->assertSame('cancelled', $noShow->fresh()->status);
        $this->assertSame('paid', $deposit->fresh()->status, 'Tiền cọc được giữ lại khi no-show.');
        $this->assertSame('confirmed', $upcoming->fresh()->status);
    }
}

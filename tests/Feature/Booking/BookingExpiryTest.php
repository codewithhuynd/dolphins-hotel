<?php

namespace Tests\Feature\Booking;

use App\Models\Booking;
use App\Models\Payment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BookingExpiryTest extends TestCase
{
    use RefreshDatabase;

    public function test_stale_pending_booking_is_auto_cancelled(): void
    {
        $stale = Booking::factory()->create(['status' => 'pending', 'booked_at' => now()->subHours(49)]);
        $fresh = Booking::factory()->create(['status' => 'pending', 'booked_at' => now()->subHour()]);
        $sameDay = Booking::factory()->create([
            'status' => 'pending',
            'booked_at' => now(),
            'check_in_date' => today()->toDateString(),
            'check_out_date' => today()->addDay()->toDateString(),
        ]);

        $this->artisan('bookings:expire')->assertSuccessful();

        $this->assertSame('cancelled', $stale->fresh()->status);
        $this->assertSame('pending', $fresh->fresh()->status);
        $this->assertSame('pending', $sameDay->fresh()->status);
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

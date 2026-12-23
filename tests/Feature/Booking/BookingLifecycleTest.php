<?php

namespace Tests\Feature\Booking;

use App\Models\Booking;
use App\Models\Payment;
use App\Models\Room;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BookingLifecycleTest extends TestCase
{
    use RefreshDatabase;

    public function test_host_confirms_checkin_and_checks_out_booking(): void
    {
        $host = User::factory()->create(['role' => 'host']);
        $booking = Booking::factory()->create([
            'status' => 'pending',
            'check_in_date' => today()->toDateString(),
            'check_out_date' => today()->addDays(2)->toDateString(),
        ]);

        $this->actingAs($host)->post(route('host.bookings.confirm', $booking))->assertRedirect();
        $booking->refresh();
        $this->assertSame('awaiting_deposit', $booking->status);
        $this->assertDatabaseHas('payments', ['booking_id' => $booking->id, 'type' => 'deposit']);

        $payment = $booking->depositPayment;
        $payment->update(['status' => 'paid', 'paid_at' => now()]);
        $booking->update(['status' => 'confirmed']);

        // Khách chỉ đặt loại phòng: lễ tân phải xếp phòng trước khi check-in.
        $this->assertNull($booking->fresh()->assigned_at);
        $booking->update(['assigned_at' => now()]);
        $this->actingAs($host)->post(route('host.check-in.store', $booking), $this->checkInData($booking))->assertSessionHas('success');
        $this->assertSame('checked_in', $booking->fresh()->status);
        $this->assertSame('occupied', $booking->room->fresh()->status);

        Payment::factory()->create(['booking_id' => $booking->id, 'type' => 'final', 'deposit_amount' => $booking->remainingToPay(), 'status' => 'paid']);

        $this->post(route('host.bookings.check-out', $booking))->assertRedirect();
        $this->assertSame('completed', $booking->fresh()->status);
        $this->assertSame('cleaning', $booking->room->fresh()->status);
    }

    public function test_host_cannot_check_in_booking_before_confirmation(): void
    {
        $host = User::factory()->create(['role' => 'host']);
        $booking = Booking::factory()->create(['status' => 'pending']);
        Payment::factory()->create(['booking_id' => $booking->id, 'status' => 'paid']);

        $this->actingAs($host)->post(route('host.check-in.store', $booking), $this->checkInData($booking))->assertSessionHasErrors('booking');

        $this->assertSame('pending', $booking->fresh()->status);
        $this->assertSame('available', Room::find($booking->room_id)->status);
    }

    public function test_host_cannot_check_in_before_check_in_date(): void
    {
        $host = User::factory()->create(['role' => 'host']);
        $booking = Booking::factory()->create(['status' => 'confirmed']);
        Payment::factory()->create(['booking_id' => $booking->id, 'status' => 'paid']);

        $booking->update(['assigned_at' => now()]);

        $this->actingAs($host)->post(route('host.check-in.store', $booking), $this->checkInData($booking))
            ->assertSessionHasErrors(['booking' => 'Chưa đến ngày nhận phòng ('.$booking->check_in_date->format('d/m/Y').').']);

        $this->assertSame('confirmed', $booking->fresh()->status);
    }
}

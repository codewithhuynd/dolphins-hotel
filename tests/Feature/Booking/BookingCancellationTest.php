<?php

namespace Tests\Feature\Booking;

use App\Models\Booking;
use App\Models\BookingCancellation;
use App\Models\Payment;
use App\Models\Room;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class BookingCancellationTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_submits_bank_details_and_host_completes_refund(): void
    {
        Storage::fake('public');
        Storage::fake('local');
        $guest = User::factory()->create(['role' => 'guest']);
        $host = User::factory()->create(['role' => 'host']);
        $booking = Booking::factory()->create(['user_id' => $guest->id, 'status' => 'confirmed']);
        $payment = Payment::factory()->create(['booking_id' => $booking->id, 'status' => 'paid']);

        $this->actingAs($guest)->post(route('guest.bookings.cancel', $booking), [
            'reason' => 'Thay đổi kế hoạch cá nhân',
            'bank_name' => 'Ngân hàng mẫu',
            'bank_account_number' => '1234567890',
            'bank_account_name' => 'NGUYEN VAN A',
        ])->assertRedirect(route('guest.bookings.index'));

        $cancellation = BookingCancellation::firstOrFail();
        $this->assertFalse($cancellation->refund_completed);
        $this->assertSame('cancelled', $booking->fresh()->status);

        $this->actingAs($host)->post(route('host.refunds.store', $booking), [
            'source' => 'tx:'.$payment->transactions()->value('id'),
            'amount' => '300000',
            'method' => 'banking',
            'bank_name' => $cancellation->bank_name,
            'bank_account_number' => $cancellation->bank_account_number,
            'bank_account_name' => $cancellation->bank_account_name,
            'reference_code' => 'REF-12345',
            'refund_done' => '1',
            'idempotency_key' => 'k-1',
        ])->assertRedirect(route('host.refunds.show', $booking));

        $this->assertTrue($cancellation->fresh()->refund_completed);
        $this->assertSame('refunded', $payment->fresh()->status);
    }

    public function test_late_guest_cancellation_forfeits_deposit_without_bank_info(): void
    {
        $booking = Booking::factory()->create([
            'status' => 'confirmed',
            'check_in_date' => today()->addDay()->toDateString(),
            'check_out_date' => today()->addDays(2)->toDateString(),
        ]);
        Payment::factory()->create(['booking_id' => $booking->id, 'status' => 'paid']);

        $this->actingAs($booking->user)
            ->post(route('guest.bookings.cancel', $booking), ['reason' => 'Thay đổi kế hoạch đột xuất'])
            ->assertSessionHas('success');

        $cancellation = $booking->fresh()->cancellation;
        $this->assertSame('cancelled', $booking->fresh()->status);
        $this->assertTrue((bool) $cancellation->refund_completed, 'Huỷ muộn: không có khoản hoàn tiền nào cần xử lý.');
        $this->assertNull($cancellation->bank_name);
    }

    public function test_early_guest_cancellation_still_requires_bank_info_for_refund(): void
    {
        $booking = Booking::factory()->create(['status' => 'confirmed']);
        Payment::factory()->create(['booking_id' => $booking->id, 'status' => 'paid']);

        $this->actingAs($booking->user)
            ->post(route('guest.bookings.cancel', $booking), ['reason' => 'Thay đổi kế hoạch đột xuất'])
            ->assertSessionHasErrors(['bank_name', 'bank_account_number', 'bank_account_name']);

        $this->assertSame('confirmed', $booking->fresh()->status);
    }

    public function test_cancelling_booking_does_not_free_room_occupied_by_another_guest(): void
    {
        $host = User::factory()->create(['role' => 'host']);
        $room = Room::factory()->create(['status' => 'occupied']);
        $booking = Booking::factory()->create(['room_id' => $room->id, 'status' => 'awaiting_deposit']);

        $this->actingAs($host)
            ->post(route('host.bookings.cancel', $booking), ['reason' => 'Khách yêu cầu huỷ'])
            ->assertSessionHas('success');

        $this->assertSame('cancelled', $booking->fresh()->status);
        $this->assertSame('occupied', $room->fresh()->status);
    }
}

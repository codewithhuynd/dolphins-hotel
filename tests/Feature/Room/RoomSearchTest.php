<?php

namespace Tests\Feature\Room;

use App\Models\Booking;
use App\Models\Room;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RoomSearchTest extends TestCase
{
    use RefreshDatabase;

    public function test_search_hides_rooms_with_overlapping_active_bookings_but_keeps_cancelled_ones(): void
    {
        $guest = User::factory()->create(['role' => 'guest']);
        $overlappingRoom = $this->createRoom('ROOM-OVERLAP');
        $availableRoom = $this->createRoom('ROOM-AVAILABLE');

        $booking = $this->createBooking($guest->id, $overlappingRoom->id, 'confirmed');
        $this->createBooking($guest->id, $availableRoom->id, 'cancelled');

        $response = $this->get(route('rooms.index', [
            'check_in' => now()->addDays(3)->toDateString(),
            'check_out' => now()->addDays(5)->toDateString(),
        ]));

        $response->assertOk();
        $response->assertSee($availableRoom->room_name);
        $response->assertDontSee($overlappingRoom->room_name);
        $response->assertSee('name="check_in"', false);
        $response->assertSee('name="check_out"', false);
    }

    public function test_search_rejects_invalid_date_range(): void
    {
        $this->get(route('rooms.index', [
            'check_in' => now()->addDays(3)->toDateString(),
            'check_out' => now()->addDays(2)->toDateString(),
        ]))->assertSessionHasErrors('check_out');
    }

    public function test_selected_dates_are_prefilled_on_booking_form(): void
    {
        $room = $this->createRoom('ROOM-PREFILL');
        $checkIn = now()->addDays(3)->toDateString();
        $checkOut = now()->addDays(5)->toDateString();

        $guest = User::factory()->create(['role' => 'guest']);

        $this->actingAs($guest)->get(route('guest.bookings.create', [
            'roomType' => $room->roomType,
            'check_in' => $checkIn,
            'check_out' => $checkOut,
        ]))
            ->assertOk()
            ->assertSee('value="'.$checkIn.'"', false)
            ->assertSee('value="'.$checkOut.'"', false);
    }

    private function createRoom(string $code): Room
    {
        return Room::factory()->create([
            'room_code' => $code,
            'room_name' => $code,
            'price' => 500000,
            'capacity' => 2,
            'status' => 'available',
        ]);
    }

    private function createBooking(int $userId, int $roomId, string $status): Booking
    {
        static $code = 0;

        return Booking::create([
            'booking_code' => 'BK-SEARCH-'.++$code,
            'user_id' => $userId,
            'room_id' => $roomId,
            'room_type_id' => Room::find($roomId)->room_type_id,
            'check_in_date' => now()->addDays(4)->toDateString(),
            'check_out_date' => now()->addDays(6)->toDateString(),
            'guest_count' => 1,
            'contact_name' => 'Khách kiểm thử',
            'contact_phone' => '0900000000',
            'room_price' => 500000,
            'total_price' => 1000000,
            'deposit_amount' => 300000,
            'status' => $status,
            'booked_at' => now(),
        ]);
    }

    public function test_maintenance_room_is_hidden_and_cannot_be_booked(): void
    {
        $guest = User::factory()->create(['role' => 'guest']);
        $room = Room::factory()->create(['room_name' => 'Phong Dang Bao Tri', 'status' => 'maintenance']);

        $this->get(route('rooms.index'))->assertOk()->assertDontSee('Phong Dang Bao Tri');

        // Loại phòng chỉ có phòng đang bảo trì: S = 0 nên không nhận đặt.
        $this->actingAs($guest)->get(route('guest.bookings.create', $room->roomType))->assertRedirect(route('room-types.show', $room->roomType));

        $this->actingAs($guest)->post(route('guest.bookings.store', $room->roomType), [
            'check_in_date' => today()->addDays(5)->toDateString(),
            'check_out_date' => today()->addDays(6)->toDateString(),
            'guest_count' => 1,
            'contact_name' => 'Khách',
            'contact_phone' => '0900000000',
        ])->assertSessionHasErrors('room');

        $this->assertSame(0, Booking::count());
    }

    public function test_room_list_ignores_invalid_sort_value(): void
    {
        Room::factory()->create();

        $this->get('/rooms?sort_price=abc&capacity=xyz&price=free')->assertOk();
        $this->get('/?sort_price=abc')->assertOk();
    }

    public function test_guest_filter_four_means_room_types_for_four_or_more(): void
    {
        Room::factory()->create(['capacity' => 2]);
        $big = Room::factory()->create(['capacity' => 6]);

        $this->assertSame([$big->room_type_id], \App\Http\Controllers\Guest\RoomController::search(['guests' => '4'])->pluck('id')->all());
    }
}

<?php

namespace Tests\Feature\Room;

use App\Models\Booking;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Giai đoạn 1: loại phòng + QĐ03 (còn phòng theo loại) + QĐ15 (không xóa loại phòng đang dùng).
 */
class RoomTypeTest extends TestCase
{
    use RefreshDatabase;

    private function day(int $offset): string
    {
        return today()->addDays($offset)->toDateString();
    }

    private function typeWithRooms(int $count, array $attributes = []): RoomType
    {
        $type = RoomType::factory()->create($attributes);
        Room::factory()->count($count)->ofType($type)->create();

        return $type;
    }

    private function book(RoomType $type, int $from, int $to, string $status = 'confirmed'): Booking
    {
        return Booking::factory()->create([
            'room_type_id' => $type->id,
            'room_id' => null,
            'check_in_date' => $this->day($from),
            'check_out_date' => $this->day($to),
            'status' => $status,
        ]);
    }

    public function test_qd03_available_count_uses_peak_bookings_per_night(): void
    {
        $type = $this->typeWithRooms(3);
        $this->book($type, 10, 15);
        $this->book($type, 12, 14);
        $this->book($type, 13, 16);

        // Đêm 13 và 14 có đủ 3 đơn → hết chỗ.
        $this->assertSame(0, $type->availableCount($this->day(13), $this->day(15)));
        // Đêm 15 chỉ còn đơn 13→16, đêm 16 trống → còn 2 phòng.
        $this->assertSame(2, $type->availableCount($this->day(15), $this->day(17)));
        // Đêm 10, 11 mới có 1 đơn.
        $this->assertSame(2, $type->availableCount($this->day(10), $this->day(12)));
    }

    public function test_qd03_maintenance_rooms_are_not_counted(): void
    {
        $type = $this->typeWithRooms(2);
        $type->rooms()->first()->update(['status' => 'maintenance']);

        $this->assertSame(1, $type->sellableRoomCount());
        $this->assertSame(1, $type->availableCount($this->day(3), $this->day(5)));

        $this->book($type, 3, 5);
        $this->assertSame(0, $type->availableCount($this->day(3), $this->day(5)));
    }

    public function test_qd03_cancelled_bookings_are_not_counted(): void
    {
        $type = $this->typeWithRooms(1);
        $this->book($type, 3, 5, 'cancelled');

        $this->assertSame(1, $type->availableCount($this->day(3), $this->day(5)));
    }

    public function test_available_count_can_ignore_one_booking(): void
    {
        $type = $this->typeWithRooms(1);
        $booking = $this->book($type, 3, 5);

        $this->assertSame(0, $type->availableCount($this->day(3), $this->day(5)));
        $this->assertSame(1, $type->availableCount($this->day(3), $this->day(5), $booking->id));
    }

    public function test_guest_search_shows_room_types_without_room_codes(): void
    {
        $type = $this->typeWithRooms(3, ['name' => 'Deluxe Biển', 'price' => 850000, 'capacity' => 4]);
        $this->book($type, 3, 5);

        $this->get(route('rooms.index', ['check_in' => $this->day(3), 'check_out' => $this->day(5), 'guests' => 2]))
            ->assertOk()
            ->assertSee('Deluxe Biển')
            ->assertSee('Còn 2 phòng')
            ->assertSee('1.700.000 VND')
            ->assertDontSee($type->rooms()->first()->room_code);
    }

    public function test_room_type_detail_shows_check_in_and_out_times(): void
    {
        $type = $this->typeWithRooms(1, ['name' => 'Suite']);

        $this->get(route('room-types.show', $type))
            ->assertOk()
            ->assertSee('Suite')
            ->assertSee('14:00')
            ->assertSee('12:00');
    }

    public function test_host_manages_room_types(): void
    {
        $host = User::factory()->create(['role' => 'host']);

        $this->actingAs($host)->post(route('host.room-types.store'), [
            'name' => 'Family',
            'price' => '650.000',
            'capacity' => 3,
            'description' => 'Phòng gia đình',
            'is_active' => '1',
        ])->assertRedirect(route('host.room-types.index'));

        $type = RoomType::where('name', 'Family')->sole();
        $this->assertSame(650000.0, (float) $type->price);

        $this->actingAs($host)->post(route('host.room-types.store'), ['name' => 'Family', 'price' => 1, 'capacity' => 11])
            ->assertSessionHasErrors(['name', 'capacity']);

        $this->actingAs($host)->put(route('host.room-types.update', $type), [
            'name' => 'Family', 'price' => 700000, 'capacity' => 3, 'is_active' => '1',
        ])->assertRedirect(route('host.room-types.edit', $type));

        $this->assertSame(700000.0, (float) $type->fresh()->price);
    }

    public function test_room_form_requires_uppercase_unique_code_and_room_type(): void
    {
        $host = User::factory()->create(['role' => 'host']);
        $type = RoomType::factory()->create();
        Room::factory()->ofType($type)->create(['room_code' => 'A101']);

        $this->actingAs($host)->post(route('host.rooms.store'), ['room_code' => 'a102', 'floor' => 1, 'status' => 'available'])
            ->assertSessionHasErrors(['room_code', 'room_type_id']);

        $this->actingAs($host)->post(route('host.rooms.store'), ['room_code' => 'A101', 'room_type_id' => $type->id, 'floor' => 1, 'status' => 'available'])
            ->assertSessionHasErrors('room_code');

        $this->actingAs($host)->post(route('host.rooms.store'), [
            'room_code' => 'A102', 'room_type_id' => $type->id, 'floor' => 1, 'note' => 'Gần thang máy', 'status' => 'available',
        ])->assertRedirect(route('host.rooms.index'));

        $room = Room::where('room_code', 'A102')->sole();
        $this->assertSame('Gần thang máy', $room->note);
        $this->assertSame((float) $type->price, $room->price);
        $this->assertSame($type->capacity, $room->capacity);
    }

    public function test_qd15_room_type_with_rooms_or_open_bookings_cannot_be_deleted(): void
    {
        $host = User::factory()->create(['role' => 'host']);
        $type = $this->typeWithRooms(1);

        $this->actingAs($host)->delete(route('host.room-types.destroy', $type))->assertSessionHas('error');
        $this->assertModelExists($type);

        $empty = RoomType::factory()->create();
        $this->book($empty, 3, 5);

        $this->actingAs($host)->delete(route('host.room-types.destroy', $empty))->assertSessionHas('error');
        $this->assertModelExists($empty);

        $unused = RoomType::factory()->create();
        $this->actingAs($host)->delete(route('host.room-types.destroy', $unused))->assertRedirect(route('host.room-types.index'));
        $this->assertModelMissing($unused);
    }

    public function test_receptionist_cannot_manage_room_types(): void
    {
        $receptionist = User::factory()->create(['role' => 'receptionist']);

        $this->actingAs($receptionist)->get(route('host.room-types.index'))->assertForbidden();
    }
}

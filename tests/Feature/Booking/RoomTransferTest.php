<?php

namespace Tests\Feature\Booking;

use App\Models\Booking;
use App\Models\Room;
use App\Models\RoomAssignment;
use App\Models\RoomStatusLog;
use App\Models\RoomType;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Giai đoạn 4 - Đổi phòng cho khách đang lưu trú (UC12, MH15, QĐ13).
 */
class RoomTransferTest extends TestCase
{
    use RefreshDatabase;

    private User $receptionist;

    private User $guest;

    private RoomType $standard;

    private RoomType $deluxe;

    private Room $current;

    private Room $sameType;

    private Room $deluxeRoom;

    private Booking $booking;

    protected function setUp(): void
    {
        parent::setUp();

        $this->receptionist = User::factory()->create(['role' => 'receptionist', 'full_name' => 'Lễ Tân Mai']);
        $this->guest = User::factory()->create(['role' => 'guest']);
        $this->standard = RoomType::factory()->create(['name' => 'Standard', 'capacity' => 2, 'price' => 500000]);
        $this->deluxe = RoomType::factory()->create(['name' => 'Deluxe', 'capacity' => 3, 'price' => 800000]);

        $this->current = Room::factory()->ofType($this->standard)->create(['room_code' => 'S101', 'floor' => 1, 'status' => 'occupied']);
        $this->sameType = Room::factory()->ofType($this->standard)->create(['room_code' => 'S102', 'floor' => 1, 'status' => 'available']);
        $this->deluxeRoom = Room::factory()->ofType($this->deluxe)->create(['room_code' => 'D201', 'floor' => 2, 'status' => 'available']);

        // Nhận phòng hôm qua, trả phòng sau 2 ngày nữa: 3 đêm, còn lại 2 đêm.
        $this->booking = Booking::factory()->create([
            'booking_code' => 'BK-DOIPHONG',
            'user_id' => $this->guest->id,
            'room_type_id' => $this->standard->id,
            'room_id' => $this->current->id,
            'assigned_at' => now()->subDays(2),
            'status' => 'checked_in',
            'checked_in_at' => now()->subDay(),
            'guest_count' => 2,
            'room_price' => 500000,
            'total_price' => 1500000,
            'check_in_date' => today()->subDay()->toDateString(),
            'check_out_date' => today()->addDays(2)->toDateString(),
        ]);
    }

    private function transfer(Room|int $room, array $overrides = [])
    {
        return $this->actingAs($this->receptionist)
            ->from(route('host.stays.transfer', $this->booking))
            ->post(route('host.stays.transfer.store', $this->booking), array_merge([
                'room_id' => $room instanceof Room ? $room->id : $room,
                'cause' => 'hotel_fault',
                'reason' => 'Điều hòa phòng S101 hỏng',
                'old_room_status' => 'maintenance',
            ], $overrides));
    }

    public function test_transfer_screen_lists_same_type_first_then_other_types(): void
    {
        $this->actingAs($this->receptionist)->get(route('host.stays.show', $this->booking))
            ->assertSee(route('host.stays.transfer', $this->booking));

        $this->actingAs($this->receptionist)->get(route('host.stays.transfer', $this->booking))
            ->assertOk()
            ->assertSee('S101')
            ->assertSee('2 đêm')
            ->assertSee('Lỗi khách sạn')->assertSee('Khách yêu cầu')
            ->assertSeeInOrder(['S102', 'cùng loại', 'D201'])
            ->assertSee('+600.000 VND');
    }

    public function test_hotel_fault_transfer_keeps_price_even_when_upgrading(): void
    {
        $this->transfer($this->deluxeRoom)
            ->assertRedirect(route('host.stays.show', $this->booking))
            ->assertSessionHas('success', fn ($m) => str_contains($m, 'S101 → D201'))
            ->assertSessionHas('transfer_slip');

        $booking = $this->booking->fresh();
        $this->assertSame($this->deluxeRoom->id, $booking->room_id);
        $this->assertSame($this->deluxe->id, $booking->room_type_id);
        $this->assertEquals(1500000, (float) $booking->total_price);
        $this->assertSame('checked_in', $booking->status);

        $this->assertSame('occupied', $this->deluxeRoom->fresh()->status);
        $this->assertSame('maintenance', $this->current->fresh()->status);
        $this->assertSame(2, RoomStatusLog::where('source', RoomStatusLog::SOURCE_TRANSFER)->where('booking_id', $booking->id)->count());

        $assignment = RoomAssignment::sole();
        $this->assertSame(
            ['transfer', 'hotel_fault', 'Điều hòa phòng S101 hỏng', $this->current->id, $this->deluxeRoom->id, 0.0, $this->receptionist->id],
            [$assignment->action, $assignment->cause, $assignment->reason, $assignment->from_room_id, $assignment->room_id, $assignment->price_difference, $assignment->assigned_by_user_id]
        );

        $this->assertSame('Bạn đã được đổi phòng', $this->guest->notifications()->first()?->data['title']);

        $this->actingAs($this->receptionist)->get(route('host.bookings.show', $this->booking))
            ->assertSee('Lịch sử xếp / đổi phòng')
            ->assertSee('Đổi phòng · Lỗi khách sạn')
            ->assertSee(route('host.room-transfers.slip', $assignment));

        $this->actingAs($this->receptionist)->get(route('host.room-transfers.slip', $assignment))
            ->assertOk()
            ->assertSee('PHIẾU ĐỔI PHÒNG')
            ->assertSee('S101')->assertSee('D201')
            ->assertSee('Điều hòa phòng S101 hỏng');
    }

    public function test_guest_request_standard_to_deluxe_adds_remaining_nights_difference(): void
    {
        $this->transfer($this->deluxeRoom, ['cause' => 'guest_request', 'reason' => 'Khách muốn phòng rộng hơn', 'old_room_status' => 'cleaning'])
            ->assertSessionHas('success', fn ($m) => str_contains($m, '+600.000 VND'));

        // 2 đêm còn lại × (800.000 - 500.000) = 600.000.
        $this->assertEquals(2100000, (float) $this->booking->fresh()->total_price);
        $this->assertEquals(600000, RoomAssignment::sole()->price_difference);
        $this->assertSame('cleaning', $this->current->fresh()->status);
    }

    public function test_guest_request_to_cheaper_type_gives_negative_difference(): void
    {
        $this->booking->update(['room_type_id' => $this->deluxe->id, 'room_price' => 800000, 'total_price' => 2400000]);
        $this->current->update(['room_type_id' => $this->deluxe->id]);

        $this->transfer($this->sameType, ['cause' => 'guest_request', 'reason' => 'Khách muốn tiết kiệm'])->assertSessionHas('success');

        $this->assertEquals(1800000, (float) $this->booking->fresh()->total_price);
        $this->assertEquals(-600000, RoomAssignment::sole()->price_difference);
    }

    public function test_guest_request_within_same_type_has_no_difference(): void
    {
        $this->transfer($this->sameType, ['cause' => 'guest_request', 'reason' => 'Khách muốn phòng yên tĩnh'])->assertSessionHas('success');

        $this->assertEquals(1500000, (float) $this->booking->fresh()->total_price);
    }

    public function test_missing_reason_is_blocked(): void
    {
        $this->transfer($this->sameType, ['reason' => '   '])
            ->assertSessionHasErrors(['reason' => 'Vui lòng nhập lý do đổi phòng.']);

        $this->transfer($this->sameType, ['reason' => str_repeat('a', 256)])
            ->assertSessionHasErrors(['reason' => 'Lý do đổi phòng không được vượt quá 255 ký tự.']);

        $this->assertSame($this->current->id, $this->booking->fresh()->room_id);
        $this->assertSame(0, RoomAssignment::count());
    }

    public function test_occupied_room_is_blocked(): void
    {
        $this->sameType->update(['status' => 'occupied']);

        $this->transfer($this->sameType)->assertSessionHasErrors([
            'room_id' => 'Phòng S102 đang ở trạng thái "Có khách", chưa sẵn sàng đón khách.',
        ]);

        $this->assertSame($this->current->id, $this->booking->fresh()->room_id);
        $this->assertSame('occupied', $this->current->fresh()->status);
    }

    public function test_room_with_future_overlapping_booking_is_blocked(): void
    {
        Booking::factory()->create([
            'booking_code' => 'BK-SAPDEN01',
            'room_type_id' => $this->standard->id,
            'room_id' => $this->sameType->id,
            'assigned_at' => now(),
            'status' => 'confirmed',
            'check_in_date' => today()->addDay()->toDateString(),
            'check_out_date' => today()->addDays(4)->toDateString(),
        ]);

        $this->transfer($this->sameType)->assertSessionHasErrors([
            'room_id' => 'Phòng S102 đã xếp cho đặt phòng BK-SAPDEN01 ('.today()->addDay()->format('d/m').' - '
                .today()->addDays(4)->format('d/m').'), trùng thời gian còn lại của khách.',
        ]);

        $this->assertSame(0, RoomAssignment::count());
    }

    public function test_booking_arriving_on_checkout_day_does_not_block(): void
    {
        Booking::factory()->create([
            'room_type_id' => $this->standard->id,
            'room_id' => $this->sameType->id,
            'assigned_at' => now(),
            'status' => 'confirmed',
            'check_in_date' => today()->addDays(2)->toDateString(),
            'check_out_date' => today()->addDays(4)->toDateString(),
        ]);

        $this->transfer($this->sameType)->assertSessionHas('success');
    }

    public function test_room_too_small_or_type_fully_booked_is_blocked(): void
    {
        $single = RoomType::factory()->create(['name' => 'Single', 'capacity' => 1, 'price' => 300000]);
        $singleRoom = Room::factory()->ofType($single)->create(['room_code' => 'N301', 'status' => 'available']);

        $this->transfer($singleRoom)->assertSessionHasErrors(['room_id' => 'Phòng N301 (Single) chỉ chứa tối đa 1 khách, không đủ cho 2 khách.']);

        // Một đơn Deluxe chưa xếp phòng đã giữ hết 1 phòng Deluxe cho đêm mai (QĐ03).
        Booking::factory()->create([
            'room_type_id' => $this->deluxe->id,
            'room_id' => null,
            'status' => 'confirmed',
            'check_in_date' => today()->addDay()->toDateString(),
            'check_out_date' => today()->addDays(3)->toDateString(),
        ]);

        $this->transfer($this->deluxeRoom)->assertSessionHasErrors([
            'room_id' => 'Loại Deluxe không còn chỗ trong thời gian còn lại (các đặt phòng đã nhận đủ số phòng của loại).',
        ]);
    }

    public function test_only_checked_in_booking_can_be_transferred(): void
    {
        $this->booking->update(['status' => 'confirmed']);

        $this->actingAs($this->receptionist)->get(route('host.stays.transfer', $this->booking))
            ->assertRedirect(route('host.bookings.show', $this->booking))
            ->assertSessionHas('error');

        $this->transfer($this->sameType)->assertSessionHasErrors('room_id');
        $this->assertSame(0, RoomAssignment::count());
    }

    public function test_old_room_to_maintenance_warns_about_upcoming_bookings(): void
    {
        Booking::factory()->create([
            'booking_code' => 'BK-KHACHSAU',
            'room_type_id' => $this->standard->id,
            'room_id' => $this->current->id,
            'assigned_at' => now(),
            'status' => 'confirmed',
            'check_in_date' => today()->addDays(3)->toDateString(),
            'check_out_date' => today()->addDays(5)->toDateString(),
        ]);

        $this->transfer($this->sameType)
            ->assertSessionHas('success')
            ->assertSessionHas('warning', fn ($m) => str_contains($m, 'BK-KHACHSAU') && str_contains($m, 'xếp lại phòng khác'));

        $this->assertSame('maintenance', $this->current->fresh()->status);
    }
}

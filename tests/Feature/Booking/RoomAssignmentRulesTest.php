<?php

namespace Tests\Feature\Booking;

use App\Models\Booking;
use App\Models\Payment;
use App\Models\Room;
use App\Models\RoomAssignment;
use App\Models\RoomType;
use App\Models\StayGuest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Giai đoạn 3 - Xếp phòng (UC09, MH12) theo QĐ10 và check-in khai báo đủ khách.
 */
class RoomAssignmentRulesTest extends TestCase
{
    use RefreshDatabase;

    private User $receptionist;

    private RoomType $standard;

    private RoomType $deluxe;

    protected function setUp(): void
    {
        parent::setUp();

        $this->receptionist = User::factory()->create(['role' => 'receptionist']);
        $this->standard = RoomType::factory()->create(['name' => 'Standard', 'capacity' => 2, 'price' => 500000]);
        $this->deluxe = RoomType::factory()->create(['name' => 'Deluxe', 'capacity' => 3, 'price' => 800000]);
    }

    private function confirmed(int $from, int $to, array $attributes = []): Booking
    {
        return Booking::factory()->create(array_merge([
            'room_type_id' => $this->standard->id,
            'room_id' => null,
            'status' => 'confirmed',
            'check_in_date' => today()->addDays($from)->toDateString(),
            'check_out_date' => today()->addDays($to)->toDateString(),
        ], $attributes));
    }

    private function assignedTo(Room $room, int $from, int $to, array $attributes = []): Booking
    {
        return $this->confirmed($from, $to, array_merge(['room_id' => $room->id, 'assigned_at' => now()], $attributes));
    }

    private function assign(Booking $booking, Room $room, array $extra = [])
    {
        return $this->actingAs($this->receptionist)
            ->from(route('host.room-assignments.show', $booking))
            ->post(route('host.room-assignments.store', $booking), ['room_id' => $room->id] + $extra);
    }

    public function test_assignment_screen_lists_only_rooms_of_booked_type_suitable_first(): void
    {
        $busy = Room::factory()->ofType($this->standard)->create(['room_code' => 'S101', 'floor' => 1]);
        Room::factory()->ofType($this->standard)->create(['room_code' => 'S102', 'floor' => 1, 'note' => 'Gần thang máy']);
        Room::factory()->ofType($this->deluxe)->create(['room_code' => 'D201', 'floor' => 2]);
        $this->assignedTo($busy, 9, 12);

        $booking = $this->confirmed(10, 12);

        $this->actingAs($this->receptionist)->get(route('host.room-assignments.show', $booking))
            ->assertOk()
            ->assertSee('S101')->assertSee('S102')
            ->assertDontSee('D201')
            ->assertSee('Gần thang máy')
            ->assertSeeInOrder(['S102', 'Phù hợp', 'S101', 'trùng thời gian']);
    }

    public function test_assignment_screen_shows_previous_and_next_guest(): void
    {
        $room = Room::factory()->ofType($this->standard)->create(['room_code' => 'S101']);
        $this->assignedTo($room, 5, 10);
        $this->assignedTo($room, 12, 14);

        $booking = $this->confirmed(10, 12);

        $this->actingAs($this->receptionist)->get(route('host.room-assignments.show', $booking))
            ->assertSee('Khách trước: trả ngày '.today()->addDays(10)->format('d/m'))
            ->assertSee('Khách sau: nhận ngày '.today()->addDays(12)->format('d/m'))
            ->assertSee('Phù hợp');
    }

    public function test_10_15_vs_13_18_in_same_room_is_blocked(): void
    {
        $room = Room::factory()->ofType($this->standard)->create(['room_code' => 'S101']);
        $first = $this->assignedTo($room, 10, 15, ['booking_code' => 'BK-DAU00001']);
        $second = $this->confirmed(13, 18);

        $this->assign($second, $room)->assertSessionHasErrors([
            'room_id' => 'Phòng S101 đã có đặt phòng BK-DAU00001 trùng thời gian ('.$first->check_in_date->format('d/m/Y')
                .' - '.$first->check_out_date->format('d/m/Y').'). Vui lòng chọn phòng khác.',
        ]);

        $this->assertNull($second->fresh()->room_id);
    }

    public function test_10_15_vs_15_18_in_same_room_is_allowed(): void
    {
        $room = Room::factory()->ofType($this->standard)->create(['room_code' => 'S101']);
        $this->assignedTo($room, 10, 15);
        $second = $this->confirmed(15, 18);

        $this->assign($second, $room)->assertSessionHas('success');
        $this->assertSame($room->id, $second->fresh()->room_id);
    }

    public function test_room_of_other_type_cannot_be_assigned_by_direct_post(): void
    {
        $deluxeRoom = Room::factory()->ofType($this->deluxe)->create(['room_code' => 'D201']);
        $booking = $this->confirmed(10, 12);

        $this->assign($booking, $deluxeRoom)->assertSessionHasErrors([
            'room_id' => 'Phòng D201 thuộc loại Deluxe, không đúng loại Standard khách đã đặt.',
        ]);
    }

    public function test_awaiting_deposit_booking_cannot_be_assigned(): void
    {
        $room = Room::factory()->ofType($this->standard)->create();
        $booking = $this->confirmed(10, 12, ['status' => 'awaiting_deposit', 'booking_code' => 'BK-CHUACOC1']);

        $this->assign($booking, $room)->assertSessionHasErrors([
            'room_id' => 'Đặt phòng BK-CHUACOC1 chưa thanh toán cọc, chưa thể xếp phòng.',
        ]);
    }

    public function test_consolidation_suggestion_moves_blocking_booking_in_one_transaction(): void
    {
        $s101 = Room::factory()->ofType($this->standard)->create(['room_code' => 'S101', 'floor' => 1]);
        $s102 = Room::factory()->ofType($this->standard)->create(['room_code' => 'S102', 'floor' => 1]);
        $x = $this->assignedTo($s101, 10, 12, ['booking_code' => 'BK-DONPHONG']);
        $this->assignedTo($s102, 12, 14);

        // Loại Standard còn 1 chỗ mỗi đêm (QĐ03) nhưng không phòng nào trống liền 11 → 13.
        $booking = $this->confirmed(11, 13, ['booking_code' => 'BK-CANXEP01']);

        $this->actingAs($this->receptionist)->get(route('host.room-assignments.show', $booking))
            ->assertSee('Hiện không có phòng nào đáp ứng yêu cầu')
            ->assertSee('Gợi ý dồn phòng')
            ->assertSee('BK-DONPHONG')
            ->assertSee('Áp dụng');

        $this->actingAs($this->receptionist)
            ->post(route('host.room-assignments.consolidate', $booking), [
                'move_booking_id' => $x->id, 'from_room_id' => $s101->id, 'to_room_id' => $s102->id,
            ])
            ->assertRedirect(route('host.room-assignments.show', $booking))
            ->assertSessionHas('success');

        $this->assertSame($s102->id, $x->fresh()->room_id);
        $this->assertSame($s101->id, $booking->fresh()->room_id);

        $moved = RoomAssignment::where('booking_id', $x->id)->sole();
        $this->assertSame(['reassign', $s101->id], [$moved->action, $moved->from_room_id]);
        $this->assertStringContainsString('Dồn phòng', $moved->reason);
        $this->assertSame('assign', RoomAssignment::where('booking_id', $booking->id)->sole()->action);
    }

    public function test_consolidation_rolls_back_when_destination_no_longer_fits(): void
    {
        $s101 = Room::factory()->ofType($this->standard)->create(['room_code' => 'S101']);
        $s102 = Room::factory()->ofType($this->standard)->create(['room_code' => 'S102']);
        $x = $this->assignedTo($s101, 10, 12);
        $this->assignedTo($s102, 11, 12);
        $booking = $this->confirmed(11, 13);

        $this->actingAs($this->receptionist)
            ->from(route('host.room-assignments.show', $booking))
            ->post(route('host.room-assignments.consolidate', $booking), [
                'move_booking_id' => $x->id, 'from_room_id' => $s101->id, 'to_room_id' => $s102->id,
            ])
            ->assertSessionHasErrors('room_id');

        $this->assertSame($s101->id, $x->fresh()->room_id);
        $this->assertNull($booking->fresh()->room_id);
        $this->assertSame(0, RoomAssignment::count());
    }

    public function test_check_in_blocked_until_booking_is_assigned(): void
    {
        $booking = $this->confirmed(0, 2);
        Payment::factory()->create(['booking_id' => $booking->id, 'amount' => 300000, 'status' => 'paid']);

        $this->actingAs($this->receptionist)->get(route('host.check-in.show', $booking))
            ->assertSee('Đặt phòng chưa được phân phòng. Vui lòng thực hiện Phân phòng trước khi check-in.')
            ->assertSee('Xếp phòng')
            ->assertDontSee('Xác nhận nhận phòng');

        $this->actingAs($this->receptionist)
            ->post(route('host.check-in.store', $booking), $this->checkInData($booking))
            ->assertSessionHasErrors('booking');

        $this->assertSame('confirmed', $booking->fresh()->status);
    }

    public function test_check_in_requires_stay_record_for_every_guest(): void
    {
        $room = Room::factory()->ofType($this->standard)->create(['room_code' => 'S101', 'status' => 'available']);
        $booking = $this->assignedTo($room, 0, 2, ['guest_count' => 2]);
        Payment::factory()->create(['booking_id' => $booking->id, 'amount' => 300000, 'status' => 'paid']);

        $this->actingAs($this->receptionist)->get(route('host.check-in.show', $booking))
            ->assertSee('Người đi cùng (1 người)')
            ->assertSee('companions[0][full_name]', false);

        $this->actingAs($this->receptionist)
            ->post(route('host.check-in.store', $booking), $this->checkInData($booking, ['companions' => []]))
            ->assertSessionHasErrors(['companions' => 'Đặt phòng có 2 khách: vui lòng khai báo lưu trú đủ 2 người (người đứng tên và 1 người đi cùng), hiện mới có 1 người.']);

        $this->assertSame(0, StayGuest::count());

        $this->actingAs($this->receptionist)
            ->post(route('host.check-in.store', $booking), $this->checkInData($booking))
            ->assertSessionHas('success');

        $this->assertSame('checked_in', $booking->fresh()->status);
        $this->assertSame(2, $booking->stayGuests()->count());
        $this->assertSame(1, $booking->stayGuests()->where('is_primary', true)->count());
    }

    public function test_maintenance_room_lists_upcoming_bookings_to_reassign(): void
    {
        $room = Room::factory()->ofType($this->standard)->create(['room_code' => 'S101']);
        $other = Room::factory()->ofType($this->standard)->create(['room_code' => 'S102']);
        $upcoming = $this->assignedTo($room, 5, 7, ['booking_code' => 'BK-SAPTOI01']);

        $this->actingAs($this->receptionist)
            ->from(route('host.room-status.show', $room))
            ->post(route('host.room-status.update', $room), ['status' => 'maintenance', 'note' => 'Hỏng điều hòa'])
            ->assertSessionHasErrors('status');
        $this->assertStringContainsString('BK-SAPTOI01', session('errors')->first('status'));

        $this->actingAs($this->receptionist)->get(route('host.room-status.show', $room))
            ->assertSee('BK-SAPTOI01')
            ->assertSee('Xếp lại')
            ->assertSee(route('host.room-assignments.show', $upcoming));

        $this->assign($upcoming, $other, ['reason' => 'Phòng S101 chuẩn bị bảo trì'])->assertSessionHas('success');

        $this->actingAs($this->receptionist)
            ->post(route('host.room-status.update', $room), ['status' => 'maintenance', 'note' => 'Hỏng điều hòa'])
            ->assertSessionHas('success');
        $this->assertSame('maintenance', $room->fresh()->status);
    }

    public function test_staff_booking_list_shows_todo_box_and_filters(): void
    {
        $room = Room::factory()->ofType($this->standard)->create();
        $unassigned = $this->confirmed(3, 5, ['booking_code' => 'BK-CHUAXEP1']);
        $arrival = $this->assignedTo($room, 0, 1, ['booking_code' => 'BK-DENHNAY1']);

        $this->actingAs($this->receptionist)->get(route('host.bookings.index'))
            ->assertOk()
            ->assertSee('Việc cần làm')
            ->assertSee('Đơn chưa xếp phòng')
            ->assertSee('Khách đến hôm nay')
            ->assertSee('Khách đi hôm nay')
            ->assertSee('Cần xếp phòng sớm')
            ->assertSee('Chưa xếp phòng')
            ->assertSee(route('host.room-assignments.show', $unassigned));

        $this->actingAs($this->receptionist)->get(route('host.bookings.index', ['task' => 'unassigned']))
            ->assertSee('BK-CHUAXEP1')
            ->assertDontSee('<td style="font-weight:700;">
                        BK-DENHNAY1', false);

        $this->actingAs($this->receptionist)->get(route('host.bookings.index', ['task' => 'arrivals']))
            ->assertSee($arrival->booking_code);
    }
}

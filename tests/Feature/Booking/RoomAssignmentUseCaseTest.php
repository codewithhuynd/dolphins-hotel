<?php

namespace Tests\Feature\Booking;

use App\Models\Booking;
use App\Models\Room;
use App\Models\RoomAssignment;
use App\Models\RoomType;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RoomAssignmentUseCaseTest extends TestCase
{
    use RefreshDatabase;

    private User $receptionist;

    private User $guest;

    private Room $requested;

    private Room $other;

    private Booking $booking;

    protected function setUp(): void
    {
        parent::setUp();

        $this->receptionist = User::factory()->create(['role' => 'receptionist', 'full_name' => 'Lễ Tân Mai']);
        $this->guest = User::factory()->create(['role' => 'guest', 'full_name' => 'Khách Hùng']);

        $type = RoomType::factory()->create(['name' => 'Phòng đôi', 'capacity' => 2]);
        $this->requested = Room::factory()->ofType($type)->create(['room_code' => 'P101']);
        $this->other = Room::factory()->ofType($type)->create(['room_code' => 'P102']);

        // Luồng mới: khách đặt online chỉ chọn loại phòng, đơn đã cọc (confirmed) chưa có phòng cụ thể cho tới khi lễ tân xếp phòng.
        $this->booking = Booking::factory()->create([
            'booking_code' => 'BK-ASSIGN01',
            'user_id' => $this->guest->id,
            'room_type_id' => $type->id,
            'room_id' => null,
            'guest_count' => 2,
            'status' => 'confirmed',
            'check_in_date' => today()->addDays(10)->toDateString(),
            'check_out_date' => today()->addDays(12)->toDateString(),
        ]);
    }

    private function assign(Room|int|string $room, array $extra = [], ?Booking $booking = null, ?User $user = null)
    {
        $booking ??= $this->booking;

        return $this->actingAs($user ?? $this->receptionist)
            ->from(route('host.room-assignments.show', $booking))
            ->post(route('host.room-assignments.store', $booking), ['room_id' => $room instanceof Room ? $room->id : $room] + $extra);
    }

    public function test_main_flow_assign_requested_room(): void
    {
        $this->actingAs($this->receptionist)->get(route('host.room-assignments.index'))
            ->assertOk()->assertSee('BK-ASSIGN01')->assertSee('Chưa phân phòng');

        $this->actingAs($this->receptionist)->get(route('host.room-assignments.show', $this->booking))
            ->assertOk()
            ->assertSee('Khách Hùng')
            ->assertSee('Phòng đôi')
            ->assertSee(today()->addDays(10)->format('d/m/Y'))
            ->assertSee('P101')->assertSee('P102')
            // Trước đây có nhãn "Phòng khách chọn khi đặt"; nay khách không chọn phòng cụ thể nên mỗi phòng có kết luận QĐ10.
            ->assertSee('Phù hợp');

        $this->travelTo(now()->setTime(9, 0));
        $this->assign($this->requested, ['note' => 'Khách quen'])
            ->assertRedirect(route('host.room-assignments.show', $this->booking))
            ->assertSessionHas('success', 'Đã phân phòng P101 (Phòng đôi) cho đặt phòng BK-ASSIGN01 lúc '.now()->format('H:i d/m/Y').'.');

        $booking = $this->booking->fresh();
        $this->assertSame($this->requested->id, $booking->room_id);
        $this->assertSame($this->receptionist->id, $booking->assigned_by_user_id);
        $this->assertSame('Đã phân phòng', $booking->assignmentStatusLabel());

        $assignment = RoomAssignment::sole();
        $this->assertSame([$this->booking->id, $this->requested->id, $this->receptionist->id, 'Khách quen', 'assign'],
            [$assignment->booking_id, $assignment->room_id, $assignment->assigned_by_user_id, $assignment->note, $assignment->action]);
        $this->assertSame('Đặt phòng đã được xếp phòng', $this->guest->notifications()->first()?->data['title']);
        $this->assertTrue($assignment->assigned_at->equalTo(now()));

        $this->actingAs($this->receptionist)->get(route('host.room-assignments.index', ['state' => 'assigned']))
            ->assertSee('BK-ASSIGN01')->assertSee('Lễ Tân Mai');
    }

    public function test_main_flow_move_to_another_room_of_same_type(): void
    {
        // Sửa theo luồng mới: xếp lại phòng trước khi nhận phòng bắt buộc nhập lý do và được ghi action = reassign.
        $this->assign($this->requested)->assertSessionHas('success');

        $this->assign($this->other)->assertSessionHasErrors([
            'reason' => 'Đặt phòng BK-ASSIGN01 đã được xếp phòng P101. Vui lòng nhập lý do xếp lại phòng.',
        ]);
        $this->assertSame($this->requested->id, $this->booking->fresh()->room_id);

        $this->assign($this->other, ['reason' => 'Phòng P101 hỏng điều hòa'])
            ->assertSessionHas('success', fn ($m) => str_contains($m, 'Đã phân phòng P102') && str_contains($m, '(đổi từ phòng P101)'));

        $this->assertSame($this->other->id, $this->booking->fresh()->room_id);
        $last = RoomAssignment::latest('id')->first();
        $this->assertSame([$this->requested->id, 'reassign', 'Phòng P101 hỏng điều hòa'], [$last->from_room_id, $last->action, $last->reason]);
        $this->assertSame(['Đặt phòng đã được xếp phòng', 'Đặt phòng được đổi phòng'],
            $this->guest->notifications()->get()->pluck('data.title')->sort()->values()->all());

        $this->assign($this->other, ['reason' => 'x'])->assertSessionHasErrors('room_id');
        $this->assertSame(2, RoomAssignment::count());
    }

    public function test_a1_qd01_must_login_and_be_staff(): void
    {
        $this->get(route('host.room-assignments.index'))->assertRedirect(route('login'));
        $this->assign($this->other, user: $this->guest)->assertForbidden();

        $this->assertNull($this->booking->fresh()->assigned_at);
    }

    public function test_a2_booking_not_found(): void
    {
        $this->actingAs($this->receptionist)->get('/host/room-assignments/999999')
            ->assertRedirect(route('host.room-assignments.index'))
            ->assertSessionHas('error', 'Đặt phòng không tồn tại.');

        $this->actingAs($this->receptionist)->get(route('host.room-assignments.index', ['q' => 'BK-KHONGCO1']))
            ->assertSee('Không tìm thấy đặt phòng có mã &quot;BK-KHONGCO1&quot;. Đặt phòng không tồn tại.', false);

        $this->actingAs($this->receptionist)->get(route('host.room-assignments.index', ['q' => 'BK-ASSIGN01']))
            ->assertRedirect(route('host.room-assignments.show', $this->booking));
    }

    public function test_a3_cancelled_completed_or_checked_in_bookings_cannot_be_assigned(): void
    {
        foreach ([
            'cancelled' => 'Đặt phòng BK-ASSIGN01 đã bị hủy, không thể phân phòng.',
            'completed' => 'Đặt phòng BK-ASSIGN01 đã hoàn tất, không thể phân phòng.',
            'checked_in' => 'Khách của đặt phòng BK-ASSIGN01 đã nhận phòng, không thể phân lại phòng.',
        ] as $status => $message) {
            $this->booking->update(['status' => $status]);

            $this->actingAs($this->receptionist)->get(route('host.room-assignments.show', $this->booking))
                ->assertSee($message)->assertDontSee('Xác nhận phân phòng');
            $this->assign($this->other)->assertSessionHasErrors(['room_id' => $message]);
        }

        $this->assertNull($this->booking->fresh()->room_id);
        $this->assertSame(0, RoomAssignment::count());

        $this->actingAs($this->receptionist)->get(route('host.room-assignments.index'))
            ->assertDontSee('<td style="font-weight:700;">BK-ASSIGN01', false);
    }

    public function test_a4_no_suitable_room(): void
    {
        $this->requested->update(['status' => 'maintenance']);
        $this->other->update(['status' => 'maintenance']);

        $this->actingAs($this->receptionist)->get(route('host.room-assignments.show', $this->booking))
            ->assertSee('Hiện không có phòng nào đáp ứng yêu cầu của đặt phòng này');
    }

    public function test_a5_qd06_room_with_overlapping_booking_is_rejected(): void
    {
        Booking::factory()->create([
            'booking_code' => 'BK-TRUNG001',
            'room_id' => $this->other->id,
            'status' => 'awaiting_deposit',
            'check_in_date' => today()->addDays(11)->toDateString(),
            'check_out_date' => today()->addDays(13)->toDateString(),
        ]);

        $this->assign($this->other)->assertSessionHasErrors([
            'room_id' => 'Phòng P102 đã có đặt phòng BK-TRUNG001 trùng thời gian ('.today()->addDays(11)->format('d/m/Y')
                .' - '.today()->addDays(13)->format('d/m/Y').'). Vui lòng chọn phòng khác.',
        ]);

        $this->assertNull($this->booking->fresh()->room_id);
    }

    public function test_a5_back_to_back_and_cancelled_bookings_do_not_conflict(): void
    {
        Booking::factory()->create(['room_id' => $this->other->id, 'status' => 'confirmed',
            'check_in_date' => today()->addDays(8)->toDateString(), 'check_out_date' => today()->addDays(10)->toDateString()]);
        Booking::factory()->create(['room_id' => $this->other->id, 'status' => 'cancelled',
            'check_in_date' => today()->addDays(10)->toDateString(), 'check_out_date' => today()->addDays(12)->toDateString()]);

        $this->assign($this->other)->assertSessionHas('success');
    }

    public function test_a6_qd10_maintenance_blocked_but_cleaning_allowed_even_today(): void
    {
        // Sửa theo QĐ10 mới: trước đây phòng "Đang dọn" bị chặn nếu nhận phòng hôm nay; nay cho phép vì phòng sẽ dọn xong trước giờ nhận phòng.
        $this->other->update(['status' => 'maintenance']);
        $this->assign($this->other)->assertSessionHasErrors(['room_id' => 'Phòng P102 đang bảo trì, không thể phân bổ cho khách.']);
        $this->assertSame(0, RoomAssignment::count());

        $this->other->update(['status' => 'cleaning']);
        $this->booking->update(['check_in_date' => today()->toDateString(), 'check_out_date' => today()->addDay()->toDateString()]);
        $this->assign($this->other)->assertSessionHas('success');
        $this->assertSame($this->other->id, $this->booking->fresh()->room_id);
    }

    public function test_qd10_occupied_room_only_when_current_guest_leaves_before_check_in(): void
    {
        $this->other->update(['status' => 'occupied']);
        Booking::factory()->create(['booking_code' => 'BK-DANGO001', 'room_id' => $this->other->id, 'status' => 'checked_in',
            'check_in_date' => today()->subDay()->toDateString(), 'check_out_date' => today()->addDays(10)->toDateString()]);

        // Khách hiện tại trả ngày +10 = ngày nhận phòng của đơn → xếp được (nửa mở).
        $this->assign($this->other)->assertSessionHas('success');
    }

    public function test_qd10_occupied_room_with_overdue_guest_blocked_for_arrival_today(): void
    {
        $this->other->update(['status' => 'occupied']);
        Booking::factory()->create(['booking_code' => 'BK-QUAHAN01', 'room_id' => $this->other->id, 'status' => 'checked_in',
            'check_in_date' => today()->subDays(3)->toDateString(), 'check_out_date' => today()->subDay()->toDateString()]);
        $this->booking->update(['check_in_date' => today()->toDateString(), 'check_out_date' => today()->addDay()->toDateString()]);

        $this->assign($this->other)->assertSessionHasErrors(['room_id' => 'Phòng P102 đang có khách của đặt phòng BK-QUAHAN01 ở quá hạn trả phòng ('
            .today()->subDay()->format('d/m/Y').'), chưa thể đón khách nhận phòng hôm nay.']);
    }

    public function test_qd10_room_must_match_booked_room_type(): void
    {
        // Loại phòng so theo room_type_id, không còn suy từ sức chứa.
        $family = Room::factory()->create(['room_code' => 'P301', 'room_name' => 'Family', 'capacity' => 4]);

        $this->assign($family)->assertSessionHasErrors([
            'room_id' => 'Phòng P301 thuộc loại Family, không đúng loại Phòng đôi khách đã đặt.',
        ]);
    }

    public function test_a8_leaving_without_confirming_keeps_assignment(): void
    {
        $this->actingAs($this->receptionist)->get(route('host.room-assignments.show', $this->booking))
            ->assertSee('href="'.route('host.room-assignments.index').'" class="btn btn-light">Hủy</a>', false);

        $this->assign('')->assertSessionHasErrors(['room_id' => 'Vui lòng chọn phòng muốn phân bổ cho khách.']);
        $this->assign(999999)->assertSessionHasErrors(['room_id' => 'Phòng được chọn không tồn tại. Vui lòng chọn phòng khác.']);

        $this->assertNull($this->booking->fresh()->assigned_at);
        $this->assertSame(0, RoomAssignment::count());
    }

    public function test_a9_save_error_keeps_previous_assignment(): void
    {
        RoomAssignment::creating(fn () => throw new \RuntimeException('DB down'));

        $this->assign($this->other)->assertSessionHasErrors([
            'room_id' => 'Phân phòng thất bại do lỗi hệ thống. Thông tin phân phòng chưa thay đổi, vui lòng thử lại.',
        ]);

        $booking = $this->booking->fresh();
        $this->assertNull($booking->room_id);
        $this->assertNull($booking->assigned_at);
    }

    public function test_qd08_assignment_does_not_change_room_status(): void
    {
        $this->assign($this->other)->assertSessionHas('success');

        $this->assertSame('available', $this->other->fresh()->status);
        $this->assertSame('confirmed', $this->booking->fresh()->status);
    }

    public function test_booking_detail_shows_assignment_status_and_link(): void
    {
        $this->actingAs($this->receptionist)->get(route('host.bookings.show', $this->booking))
            ->assertSee('Chưa phân phòng')
            ->assertSee(route('host.room-assignments.show', $this->booking));
    }

    public function test_walk_in_booking_is_assigned_at_creation(): void
    {
        $this->actingAs($this->receptionist)->post(route('host.bookings.store'), [
            'action' => 'confirm',
            'room_id' => $this->other->id,
            'check_in_date' => today()->addDays(20)->toDateString(),
            'check_out_date' => today()->addDays(21)->toDateString(),
            'guest_count' => 2,
            'contact_name' => 'Khách Tại Quầy',
            'contact_phone' => '0912345678',
            'deposit_paid' => '1',
        ])->assertSessionHas('success');

        $walkIn = Booking::where('source', Booking::SOURCE_WALK_IN)->sole();
        $this->assertSame('Đã phân phòng', $walkIn->assignmentStatusLabel());
        $this->assertSame($this->receptionist->id, $walkIn->assigned_by_user_id);
        $this->assertSame($this->other->id, RoomAssignment::where('booking_id', $walkIn->id)->sole()->room_id);
    }
}

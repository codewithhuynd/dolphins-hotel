<?php

namespace Tests\Feature\Room;

use App\Models\Booking;
use App\Models\Payment;
use App\Models\Room;
use App\Models\RoomStatusLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RoomStatusUseCaseTest extends TestCase
{
    use RefreshDatabase;

    private User $receptionist;

    private Room $room;

    protected function setUp(): void
    {
        parent::setUp();

        $this->receptionist = User::factory()->create(['role' => 'receptionist', 'full_name' => 'Lễ Tân Mai']);
        $this->room = Room::factory()->create(['room_code' => 'P101', 'room_name' => 'Phòng Hướng Biển', 'capacity' => 2, 'status' => 'cleaning']);
    }

    private function change(string $status, array $extra = [], ?Room $room = null, ?User $user = null)
    {
        $room ??= $this->room;

        return $this->actingAs($user ?? $this->receptionist)
            ->from(route('host.room-status.show', $room))
            ->post(route('host.room-status.update', $room), ['status' => $status] + $extra);
    }

    private function stayingBooking(): Booking
    {
        $this->room->update(['status' => 'occupied']);

        return Booking::factory()->create([
            'booking_code' => 'BK-STAY0001',
            'room_id' => $this->room->id,
            'status' => 'checked_in',
            'check_in_date' => today()->subDay()->toDateString(),
            'check_out_date' => today()->addDay()->toDateString(),
        ]);
    }

    public function test_main_flow_receptionist_updates_room_status(): void
    {
        $this->actingAs($this->receptionist)->get(route('host.room-status.index'))
            ->assertOk()
            ->assertSee('P101')
            ->assertSee('Phòng Hướng Biển')
            ->assertSee('Đang dọn');

        $this->actingAs($this->receptionist)->get(route('host.room-status.show', $this->room))
            ->assertOk()
            ->assertSee('P101')
            ->assertSee('Phòng Hướng Biển')
            ->assertSee('Đang dọn')
            ->assertSee('Còn trống');

        $this->travelTo(now()->setTime(10, 15));
        $this->change('available', ['note' => 'Dọn xong'])
            ->assertRedirect(route('host.room-status.show', $this->room))
            ->assertSessionHas('success', 'Đã cập nhật phòng P101: "Đang dọn" → "Còn trống" lúc '.now()->format('H:i d/m/Y').' bởi Lễ Tân Mai.');

        $room = $this->room->fresh();
        $this->assertSame('available', $room->status);
        $this->assertSame($this->receptionist->id, $room->status_changed_by);
        $this->assertTrue($room->status_changed_at->equalTo(now()));

        $log = RoomStatusLog::sole();
        $this->assertSame(['cleaning', 'available', 'manual', 'Dọn xong', $this->receptionist->id],
            [$log->from_status, $log->to_status, $log->source, $log->note, $log->changed_by_user_id]);

        $this->actingAs($this->receptionist)->get(route('host.room-status.show', $this->room))
            ->assertSee('Lịch sử thay đổi trạng thái')
            ->assertSee('Dọn xong')
            ->assertSee('Lễ Tân Mai');
    }

    public function test_qd01_qd02_counts_and_filter_by_status(): void
    {
        Room::factory()->create(['room_code' => 'P201', 'status' => 'maintenance']);

        $this->actingAs($this->receptionist)->get(route('host.room-status.index', ['status' => 'maintenance']))
            ->assertOk()
            ->assertSee('P201')
            ->assertDontSee('<td style="font-weight:700;">P101</td>', false)
            ->assertSee('Bảo trì')
            ->assertSee('Có khách');
    }

    public function test_a1_must_login_and_be_staff(): void
    {
        $this->get(route('host.room-status.index'))->assertRedirect(route('login'));
        $this->post(route('host.room-status.update', $this->room), ['status' => 'available'])->assertRedirect(route('login'));

        $guest = User::factory()->create(['role' => 'guest']);
        $this->change('available', user: $guest)->assertForbidden();

        $this->assertSame('cleaning', $this->room->fresh()->status);
    }

    public function test_a2_room_not_found(): void
    {
        $this->actingAs($this->receptionist)->get('/host/room-status/999999')
            ->assertRedirect(route('host.room-status.index'))
            ->assertSessionHas('error', 'Phòng không tồn tại hoặc đã bị xóa.');

        $this->actingAs($this->receptionist)->get(route('host.room-status.index', ['q' => 'XYZ']))
            ->assertSee('Không tìm thấy phòng có mã hoặc tên &quot;XYZ&quot;. Phòng không tồn tại.', false);

        $this->actingAs($this->receptionist)->get(route('host.room-status.index', ['q' => 'P101']))
            ->assertRedirect(route('host.room-status.show', $this->room));
    }

    public function test_a3_room_with_staying_guest_cannot_become_available_or_cleaning(): void
    {
        $this->stayingBooking();

        foreach (['available', 'cleaning', 'maintenance'] as $status) {
            $this->change($status)->assertSessionHasErrors('status');
            $this->assertSame('occupied', $this->room->fresh()->status);
        }

        $this->assertStringContainsString('Phòng đang có khách lưu trú (đặt phòng BK-STAY0001',
            session('errors')->first('status'));

        $this->actingAs($this->receptionist)->get(route('host.room-status.show', $this->room))
            ->assertSee('Đang có khách lưu trú')
            ->assertSee('Không thể chuyển sang &quot;Còn trống&quot;', false);
    }

    public function test_qd04_occupied_only_via_check_in(): void
    {
        $this->room->update(['status' => 'available']);

        $this->change('occupied')->assertSessionHasErrors([
            'status' => 'Phòng chỉ chuyển sang "Có khách" khi làm thủ tục nhận phòng (check-in) cho một đặt phòng.',
        ]);

        $this->assertSame('available', $this->room->fresh()->status);
    }

    public function test_a4_cannot_put_room_with_valid_bookings_into_maintenance(): void
    {
        $this->room->update(['status' => 'available']);
        Booking::factory()->create([
            'booking_code' => 'BK-FUTURE01',
            'room_id' => $this->room->id,
            'status' => 'confirmed',
            'check_in_date' => today()->addDays(5)->toDateString(),
            'check_out_date' => today()->addDays(7)->toDateString(),
        ]);

        $this->change('maintenance')->assertSessionHasErrors('status');
        $this->assertStringContainsString('Không thể chuyển sang "Bảo trì" vì phòng còn 1 đặt phòng hợp lệ: BK-FUTURE01',
            session('errors')->first('status'));
        $this->assertSame('available', $this->room->fresh()->status);

        $this->actingAs($this->receptionist)->get(route('host.room-status.show', $this->room))
            ->assertSee('BK-FUTURE01');
    }

    public function test_a4_cancelled_or_past_bookings_do_not_block_maintenance(): void
    {
        $this->room->update(['status' => 'available']);
        Booking::factory()->create(['room_id' => $this->room->id, 'status' => 'cancelled']);
        Booking::factory()->create([
            'room_id' => $this->room->id,
            'status' => 'completed',
            'check_in_date' => today()->subDays(5)->toDateString(),
            'check_out_date' => today()->subDays(3)->toDateString(),
        ]);

        $this->change('maintenance', ['note' => 'Hỏng điều hòa'])->assertSessionHas('success');
        $this->assertSame('maintenance', $this->room->fresh()->status);
    }

    public function test_a5_invalid_or_unchanged_status(): void
    {
        $this->change('booked')->assertSessionHasErrors([
            'status' => 'Trạng thái mới không hợp lệ. Vui lòng chọn lại: Còn trống, Có khách, Đang dọn hoặc Bảo trì.',
        ]);
        $this->change('')->assertSessionHasErrors(['status' => 'Vui lòng chọn trạng thái mới cho phòng.']);
        $this->change('cleaning')->assertSessionHasErrors([
            'status' => 'Phòng đang ở trạng thái "Đang dọn". Vui lòng chọn trạng thái khác.',
        ]);

        $this->assertSame(0, RoomStatusLog::count());
    }

    public function test_a6_leaving_without_confirming_keeps_status(): void
    {
        $this->actingAs($this->receptionist)->get(route('host.room-status.show', $this->room))
            ->assertSee('href="'.route('host.room-status.index').'" class="btn btn-light">Hủy</a>', false);

        $this->assertSame('cleaning', $this->room->fresh()->status);
        $this->assertSame(0, RoomStatusLog::count());
    }

    public function test_a7_save_error_keeps_previous_status(): void
    {
        RoomStatusLog::creating(fn () => throw new \RuntimeException('DB down'));

        $this->change('available')->assertSessionHasErrors([
            'status' => 'Cập nhật trạng thái phòng thất bại do lỗi hệ thống. Phòng vẫn giữ trạng thái "Đang dọn", vui lòng thử lại.',
        ]);

        $this->assertSame('cleaning', $this->room->fresh()->status);
        $this->assertNull($this->room->fresh()->status_changed_at);
    }

    public function test_qd05_cleaning_room_does_not_take_guests_today(): void
    {
        $today = today()->toDateString();
        $tomorrow = today()->addDay()->toDateString();

        $this->assertNotNull($this->room->unavailableReason($today, $tomorrow));
        $this->assertFalse(Room::availableBetween($today, $tomorrow)->whereKey($this->room->id)->exists());

        $this->assertNull($this->room->unavailableReason($tomorrow, today()->addDays(2)->toDateString()));
    }

    public function test_qd05_qd06_check_in_blocked_when_room_cleaning_or_in_maintenance(): void
    {
        $booking = Booking::factory()->create([
            'room_id' => $this->room->id,
            'status' => 'confirmed',
            'assigned_at' => now(),
            'check_in_date' => today()->toDateString(),
            'check_out_date' => today()->addDays(2)->toDateString(),
        ]);
        Payment::factory()->create(['booking_id' => $booking->id, 'status' => 'paid']);

        $this->actingAs($this->receptionist)->post(route('host.check-in.store', $booking), $this->checkInData($booking))
            ->assertSessionHasErrors(['booking' => 'Phòng P101 đang ở trạng thái "Đang dọn", chưa sẵn sàng đón khách. Vui lòng cập nhật trạng thái phòng hoặc phân sang phòng khác.']);

        $this->room->update(['status' => 'maintenance']);
        $this->actingAs($this->receptionist)->post(route('host.check-in.store', $booking), $this->checkInData($booking))
            ->assertSessionHasErrors(['booking' => 'Phòng P101 đang ở trạng thái "Bảo trì", chưa sẵn sàng đón khách. Vui lòng cập nhật trạng thái phòng hoặc phân sang phòng khác.']);

        $this->assertSame('confirmed', $booking->fresh()->status);
    }

    public function test_qd08_check_in_and_check_out_are_logged(): void
    {
        $this->room->update(['status' => 'available']);
        RoomStatusLog::query()->delete();

        $booking = Booking::factory()->create([
            'room_id' => $this->room->id,
            'status' => 'confirmed',
            'total_price' => 300000,
            'assigned_at' => now(),
            'check_in_date' => today()->toDateString(),
            'check_out_date' => today()->addDays(2)->toDateString(),
        ]);
        Payment::factory()->create(['booking_id' => $booking->id, 'status' => 'paid']);

        $this->actingAs($this->receptionist)->post(route('host.check-in.store', $booking), $this->checkInData($booking))->assertSessionHas('success');
        $this->actingAs($this->receptionist)->post(route('host.bookings.check-out', $booking));

        $logs = RoomStatusLog::orderBy('id')->get();
        $this->assertSame([['available', 'occupied', 'check_in'], ['occupied', 'cleaning', 'check_out']],
            $logs->map(fn ($log) => [$log->from_status, $log->to_status, $log->source])->all());
        $this->assertSame([$booking->id, $booking->id], $logs->pluck('booking_id')->all());
        $this->assertSame([$this->receptionist->id, $this->receptionist->id], $logs->pluck('changed_by_user_id')->all());
    }

    public function test_qd08_mark_available_button_is_logged(): void
    {
        $this->actingAs($this->receptionist)->post(route('host.rooms.available', $this->room))
            ->assertRedirect(route('host.rooms.index'));

        $this->assertSame('Đánh dấu sẵn sàng', RoomStatusLog::sole()->note);
    }

    public function test_qd07_host_room_edit_follows_same_rules_and_is_logged(): void
    {
        $host = User::factory()->create(['role' => 'host']);
        $form = ['room_code' => 'P101', 'room_type_id' => $this->room->room_type_id, 'floor' => 3, 'note' => 'Hướng biển'];

        $this->stayingBooking();
        RoomStatusLog::query()->delete();

        $this->actingAs($host)->put(route('host.rooms.update', $this->room), $form + ['status' => 'available'])
            ->assertSessionHasErrors('status');
        $this->assertSame('occupied', $this->room->fresh()->status);
        $this->assertSame(1, $this->room->fresh()->floor);

        Booking::where('booking_code', 'BK-STAY0001')->update(['status' => 'checked_out']);

        $this->actingAs($host)->put(route('host.rooms.update', $this->room), $form + ['status' => 'cleaning'])
            ->assertRedirect(route('host.rooms.index'));

        $this->assertSame('cleaning', $this->room->fresh()->status);
        $this->assertSame('room_edit', RoomStatusLog::sole()->source);
    }

    public function test_rooms_list_links_to_status_page_with_vietnamese_labels(): void
    {
        $this->actingAs($this->receptionist)->get(route('host.rooms.index'))
            ->assertOk()
            ->assertSee(route('host.room-status.show', $this->room))
            ->assertSee('Đang dọn');
    }
}

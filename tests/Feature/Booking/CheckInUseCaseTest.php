<?php

namespace Tests\Feature\Booking;

use App\Models\Booking;
use App\Models\Payment;
use App\Models\PaymentTransaction;
use App\Models\Room;
use App\Models\RoomStatusLog;
use App\Models\StayGuest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CheckInUseCaseTest extends TestCase
{
    use RefreshDatabase;

    private User $receptionist;

    private User $guest;

    private Room $room;

    private Booking $booking;

    protected function setUp(): void
    {
        parent::setUp();

        $this->receptionist = User::factory()->create(['role' => 'receptionist', 'full_name' => 'Lễ Tân Mai']);
        $this->guest = User::factory()->create(['role' => 'guest', 'full_name' => 'Nguyễn Văn An']);
        $this->room = Room::factory()->create(['room_code' => 'P101', 'room_name' => 'Phòng Vườn', 'status' => 'available']);

        $this->booking = Booking::factory()->create([
            'booking_code' => 'BK-CHECKIN1',
            'user_id' => $this->guest->id,
            'room_id' => $this->room->id,
            'status' => 'confirmed',
            'assigned_at' => now(),
            'check_in_date' => today()->toDateString(),
            'check_out_date' => today()->addDays(2)->toDateString(),
        ]);

        Payment::factory()->create(['booking_id' => $this->booking->id, 'type' => 'deposit', 'deposit_amount' => 300000, 'status' => 'paid']);
    }

    private function submit(array $overrides = [], ?User $user = null)
    {
        return $this->actingAs($user ?? $this->receptionist)
            ->from(route('host.check-in.show', $this->booking))
            ->post(route('host.check-in.store', $this->booking), $this->checkInData($this->booking, $overrides));
    }

    private function assertNothingChanged(): void
    {
        $this->assertSame('confirmed', $this->booking->fresh()->status);
        $this->assertSame('available', $this->room->fresh()->status);
        $this->assertSame(0, StayGuest::count());
    }

    public function test_main_flow_check_in(): void
    {
        $this->actingAs($this->receptionist)->get(route('host.check-in.index'))
            ->assertOk()->assertSee('BK-CHECKIN1')->assertSee('Sẵn sàng check-in');

        $this->actingAs($this->receptionist)->get(route('host.check-in.show', $this->booking))
            ->assertOk()
            ->assertSee('Nguyễn Văn An')
            ->assertSee('P101 · Phòng Vườn')
            ->assertSee(today()->format('d/m/Y'))
            ->assertSee('Tôi đã kiểm tra giấy tờ tùy thân bản gốc');

        $this->travelTo(now()->setTime(14, 5));
        $this->submit(['full_name' => 'NGUYỄN  VĂN AN'])
            ->assertRedirect(route('host.bookings.show', $this->booking))
            ->assertSessionHas('success', 'Check-in thành công: khách NGUYỄN VĂN AN đã nhận phòng P101 lúc '.now()->format('H:i d/m/Y').'.');

        $booking = $this->booking->fresh();
        $this->assertSame('checked_in', $booking->status);
        $this->assertSame('Đang lưu trú', $booking->displayStatusLabel());
        $this->assertSame($this->receptionist->id, $booking->checked_in_by_user_id);
        $this->assertTrue($booking->checked_in_at->equalTo(now()));
        $this->assertSame('occupied', $this->room->fresh()->status);
        $this->assertSame('check_in', RoomStatusLog::sole()->source);

        $guest = StayGuest::sole();
        $this->assertSame(['NGUYỄN VĂN AN', '1990-05-20', 'cccd', '001090012345', 'Việt Nam', '2345', $this->receptionist->id],
            [$guest->full_name, $guest->date_of_birth->toDateString(), $guest->document_type, $guest->document_number,
                $guest->nationality, $guest->document_last4, $guest->recorded_by_user_id]);

        $this->assertSame('Đã check-in thành công', $this->guest->notifications()->first()?->data['title']);
    }

    public function test_qd06_document_number_is_encrypted_and_masked(): void
    {
        $this->submit()->assertSessionHas('success');

        $raw = DB::table('stay_guests')->value('document_number');
        $this->assertNotSame('001090012345', $raw);
        $this->assertStringNotContainsString('001090012345', $raw);

        $this->actingAs($this->receptionist)->get(route('host.bookings.show', $this->booking))
            ->assertSee('••••••••2345')
            ->assertDontSee('001090012345');

        $this->assertArrayNotHasKey('document_number', StayGuest::sole()->toArray());
    }

    public function test_a1_qd01_must_login_and_be_staff(): void
    {
        $this->get(route('host.check-in.index'))->assertRedirect(route('login'));
        $this->submit(user: $this->guest)->assertForbidden();

        $this->assertNothingChanged();
    }

    public function test_a2_booking_not_found(): void
    {
        $this->actingAs($this->receptionist)->get('/host/check-in/999999')
            ->assertRedirect(route('host.check-in.index'))
            ->assertSessionHas('error', 'Không tìm thấy thông tin đặt phòng.');

        $this->actingAs($this->receptionist)->get(route('host.check-in.index', ['q' => 'BK-KHONGCO1']))
            ->assertSee('Không tìm thấy thông tin đặt phòng có mã &quot;BK-KHONGCO1&quot;.', false);
    }

    public function test_a3_qd02_cancelled_or_completed_booking_is_rejected(): void
    {
        foreach ([
            'cancelled' => 'Đặt phòng BK-CHECKIN1 đã bị hủy, không thể check-in.',
            'completed' => 'Đặt phòng BK-CHECKIN1 đã hoàn tất, không thể check-in.',
        ] as $status => $message) {
            $this->booking->update(['status' => $status]);

            $this->actingAs($this->receptionist)->get(route('host.check-in.show', $this->booking))
                ->assertSee($message)->assertDontSee('Xác nhận nhận phòng');
            $this->submit()->assertSessionHasErrors(['booking' => $message]);
        }

        $this->assertSame(0, StayGuest::count());
        $this->assertSame('available', $this->room->fresh()->status);
    }

    public function test_a4_qd03_booking_must_be_assigned_first(): void
    {
        $this->booking->update(['assigned_at' => null]);

        $this->actingAs($this->receptionist)->get(route('host.check-in.show', $this->booking))
            ->assertSee('Đặt phòng chưa được phân phòng. Vui lòng thực hiện Phân phòng trước khi check-in.')
            ->assertSee(route('host.room-assignments.show', $this->booking));

        $this->submit()->assertSessionHasErrors(['booking' => 'Đặt phòng chưa được phân phòng. Vui lòng thực hiện Phân phòng trước khi check-in.']);
        $this->assertNothingChanged();
    }

    public function test_a5_qd04_documents_must_be_checked(): void
    {
        $this->submit(['document_verified' => null])->assertSessionHasErrors([
            'document_verified' => 'Bạn cần kiểm tra giấy tờ tùy thân bản gốc của khách trước khi xác nhận nhận phòng. Khách không xuất trình được giấy tờ hợp lệ thì chưa thể check-in.',
        ]);

        $this->submit(['document_number' => '12345'])->assertSessionHasErrors(['document_number' => 'Số CCCD phải gồm đúng 12 chữ số. Vui lòng kiểm tra lại.']);
        $this->submit(['document_type' => 'passport', 'document_number' => 'AB'])->assertSessionHasErrors(['document_number' => 'Số hộ chiếu gồm 6-9 ký tự chữ và số. Vui lòng kiểm tra lại.']);
        $this->submit(['date_of_birth' => today()->addDay()->toDateString()])->assertSessionHasErrors('date_of_birth');
        $this->submit(['full_name' => '', 'nationality' => ''])->assertSessionHasErrors(['full_name', 'nationality']);

        $this->assertNothingChanged();
    }

    public function test_a6_name_mismatch_must_be_fixed_or_confirmed(): void
    {
        $this->submit(['full_name' => 'Trần Thị Bình'])->assertSessionHasErrors([
            'full_name' => 'Họ tên trên giấy tờ ("Trần Thị Bình") không khớp với tên người đặt phòng ("Nguyễn Văn An"). Vui lòng kiểm tra và điều chỉnh, hoặc đánh dấu "Người nhận phòng khác người đặt" nếu đã xác minh.',
        ]);
        $this->assertNothingChanged();

        $this->submit(['full_name' => 'Trần Thị Bình', 'name_mismatch_confirmed' => '1'])->assertSessionHas('success');
        $this->assertSame('Trần Thị Bình', StayGuest::sole()->full_name);
    }

    public function test_a6_cccd_requires_vietnamese_nationality(): void
    {
        $this->submit(['nationality' => 'Hàn Quốc'])->assertSessionHasErrors([
            'nationality' => 'Căn cước công dân chỉ cấp cho công dân Việt Nam. Vui lòng kiểm tra lại quốc tịch hoặc chọn loại giấy tờ "Hộ chiếu".',
        ]);

        $this->submit(['nationality' => 'Hàn Quốc', 'document_type' => 'passport', 'document_number' => 'm1234567'])->assertSessionHas('success');
        $this->assertSame('M1234567', StayGuest::sole()->document_number);
    }

    public function test_a7_qd07_room_not_ready(): void
    {
        foreach (['maintenance' => 'Bảo trì', 'cleaning' => 'Đang dọn', 'occupied' => 'Có khách'] as $status => $label) {
            $this->room->update(['status' => $status]);

            $message = 'Phòng P101 đang ở trạng thái "'.$label.'", chưa sẵn sàng đón khách. Vui lòng cập nhật trạng thái phòng hoặc phân sang phòng khác.';
            $this->actingAs($this->receptionist)->get(route('host.check-in.show', $this->booking))->assertSee($message);
            $this->submit()->assertSessionHasErrors(['booking' => $message]);
        }

        $this->assertSame('confirmed', $this->booking->fresh()->status);
        $this->assertSame(0, StayGuest::count());
    }

    public function test_a8_qd08_deposit_must_be_paid(): void
    {
        Payment::query()->delete();
        PaymentTransaction::query()->delete();
        $this->booking->update(['status' => 'awaiting_deposit']);

        $message = 'Khách chưa thanh toán đủ tiền cọc: còn thiếu 300.000 VND. Vui lòng thu tiền trước khi nhận phòng.';

        $this->actingAs($this->receptionist)->get(route('host.check-in.index'))->assertSee('Cần xử lý');
        $this->actingAs($this->receptionist)->get(route('host.check-in.show', $this->booking))
            ->assertSee($message)
            ->assertSee(route('host.payments.record', $this->booking));

        $this->submit()->assertSessionHasErrors(['booking' => $message]);
        $this->assertSame('awaiting_deposit', $this->booking->fresh()->status);
    }

    public function test_check_in_date_window(): void
    {
        $this->booking->update(['check_in_date' => today()->addDay()->toDateString(), 'check_out_date' => today()->addDays(3)->toDateString()]);
        $this->submit()->assertSessionHasErrors(['booking' => 'Chưa đến ngày nhận phòng ('.today()->addDay()->format('d/m/Y').').']);

        $this->booking->update(['check_in_date' => today()->subDay()->toDateString(), 'check_out_date' => today()->addDay()->toDateString()]);
        $this->actingAs($this->receptionist)->get(route('host.check-in.index'))->assertSee('Đến muộn');
        $this->submit()->assertSessionHas('success');
    }

    public function test_a9_leaving_without_confirming_keeps_everything(): void
    {
        $this->actingAs($this->receptionist)->get(route('host.check-in.show', $this->booking))
            ->assertSee('href="'.route('host.check-in.index').'" class="btn btn-light">Hủy</a>', false);

        $this->assertNothingChanged();
    }

    public function test_a10_save_error_rolls_back(): void
    {
        RoomStatusLog::creating(fn () => throw new \RuntimeException('DB down'));

        $this->submit()->assertSessionHasErrors([
            'booking' => 'Check-in thất bại do lỗi hệ thống. Trạng thái đặt phòng và phòng chưa thay đổi, vui lòng thử lại.',
        ]);

        $this->assertNothingChanged();
        $this->assertNull($this->booking->fresh()->checked_in_at);
    }

    public function test_walk_in_guest_without_account_can_check_in(): void
    {
        $walkIn = Booking::factory()->create([
            'user_id' => null,
            'source' => Booking::SOURCE_WALK_IN,
            'contact_name' => 'Lê Thị Cúc',
            'room_id' => Room::factory()->create(['room_code' => 'P202']),
            'status' => 'confirmed',
            'assigned_at' => now(),
            'check_in_date' => today()->toDateString(),
            'check_out_date' => today()->addDay()->toDateString(),
        ]);
        Payment::factory()->create(['booking_id' => $walkIn->id, 'status' => 'paid']);

        $this->actingAs($this->receptionist)->post(route('host.check-in.store', $walkIn), $this->checkInData($walkIn))
            ->assertSessionHas('success');

        $this->assertSame('checked_in', $walkIn->fresh()->status);
    }

    public function test_booking_detail_links_to_check_in_page(): void
    {
        $this->actingAs($this->receptionist)->get(route('host.bookings.show', $this->booking))
            ->assertSee(route('host.check-in.show', $this->booking));
    }
}

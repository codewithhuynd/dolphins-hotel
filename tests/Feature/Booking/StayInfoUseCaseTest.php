<?php

namespace Tests\Feature\Booking;

use App\Models\Booking;
use App\Models\Payment;
use App\Models\Room;
use App\Models\StayGuest;
use App\Models\StayInfoLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class StayInfoUseCaseTest extends TestCase
{
    use RefreshDatabase;

    private User $receptionist;

    private Booking $booking;

    private StayGuest $primary;

    protected function setUp(): void
    {
        parent::setUp();

        $this->receptionist = User::factory()->create(['role' => 'receptionist', 'full_name' => 'Lễ Tân Mai']);

        $this->booking = Booking::factory()->create([
            'booking_code' => 'BK-STAYINFO',
            'user_id' => User::factory()->create(['role' => 'guest', 'full_name' => 'Nguyễn Văn An']),
            'room_id' => Room::factory()->create(['room_code' => 'P101', 'capacity' => 3]),
            'status' => 'checked_in',
            'checked_in_at' => now(),
            'check_in_date' => today()->toDateString(),
            'check_out_date' => today()->addDays(2)->toDateString(),
        ]);

        $this->primary = $this->booking->stayGuests()->create([
            'full_name' => 'Nguyễn Văn An',
            'date_of_birth' => '1990-05-20',
            'document_type' => 'cccd',
            'document_number' => '001090012345',
            'document_last4' => '2345',
            'nationality' => 'Việt Nam',
            'phone' => '0912345678',
            'is_primary' => true,
        ]);
    }

    private function form(array $primary = [], array $companions = []): array
    {
        return [
            'primary' => array_merge([
                'full_name' => 'Nguyễn Văn An',
                'date_of_birth' => '1990-05-20',
                'document_type' => 'cccd',
                'document_number' => '',
                'nationality' => 'Việt Nam',
                'phone' => '0912345678',
                'email' => '',
            ], $primary),
            'companions' => $companions,
        ];
    }

    private function save(array $data, ?User $user = null)
    {
        return $this->actingAs($user ?? $this->receptionist)
            ->from(route('host.stays.edit', $this->booking))
            ->put(route('host.stays.update', $this->booking), $data);
    }

    public function test_main_flow_view_and_update_stay_info(): void
    {
        $this->actingAs($this->receptionist)->get(route('host.stays.index'))
            ->assertOk()->assertSee('P101')->assertSee('BK-STAYINFO')->assertSee('Nguyễn Văn An');

        $this->actingAs($this->receptionist)->get(route('host.stays.show', $this->booking))
            ->assertOk()
            ->assertSee('Nguyễn Văn An')
            ->assertSee('Người đứng tên')
            ->assertSee(today()->format('d/m/Y').' - '.today()->addDays(2)->format('d/m/Y'));

        $this->actingAs($this->receptionist)->get(route('host.stays.edit', $this->booking))
            ->assertOk()->assertSee('Đang lưu ••••••••2345');

        $this->save($this->form(['phone' => '0987 654 321', 'email' => 'an@example.com'], [
            ['full_name' => 'Nguyễn Bé Na', 'date_of_birth' => '2018-01-10', 'document_type' => '', 'document_number' => '', 'nationality' => 'Việt Nam'],
        ]))
            ->assertRedirect(route('host.stays.show', $this->booking))
            ->assertSessionHas('success', 'Đã cập nhật thông tin lưu trú của đặt phòng BK-STAYINFO: Người đứng tên: số điện thoại, email; Thêm 1 người đi cùng.');

        $primary = $this->primary->fresh();
        $this->assertSame(['0987654321', 'an@example.com', '001090012345'], [$primary->phone, $primary->email, $primary->document_number]);

        $child = StayGuest::where('is_primary', false)->sole();
        $this->assertSame(['Nguyễn Bé Na', null, null], [$child->full_name, $child->document_type, $child->document_number]);

        $log = StayInfoLog::sole();
        $this->assertSame($this->receptionist->id, $log->changed_by_user_id);
        $this->actingAs($this->receptionist)->get(route('host.stays.show', $this->booking))
            ->assertSee('Nguyễn Bé Na')->assertSee('Không có giấy tờ')->assertSee('Lễ Tân Mai');
    }

    public function test_edit_and_remove_companions(): void
    {
        $companion = $this->booking->stayGuests()->create([
            'full_name' => 'Trần Thị Bình', 'date_of_birth' => '1992-02-02', 'document_type' => 'passport',
            'document_number' => 'B1234567', 'document_last4' => '4567', 'nationality' => 'Việt Nam', 'is_primary' => false,
        ]);

        $this->save($this->form([], [
            ['id' => $companion->id, 'full_name' => 'Trần Thị Bích', 'date_of_birth' => '1992-02-02', 'document_type' => 'passport', 'document_number' => '', 'nationality' => 'Việt Nam'],
        ]))->assertSessionHas('success', fn ($m) => str_contains($m, 'Sửa 1 người đi cùng'));

        $this->assertSame(['Trần Thị Bích', 'B1234567'], [$companion->fresh()->full_name, $companion->fresh()->document_number]);

        $this->save($this->form())->assertSessionHas('success', fn ($m) => str_contains($m, 'Xoá 1 người đi cùng'));
        $this->assertNull($companion->fresh());
    }

    public function test_no_change_is_reported(): void
    {
        $this->save($this->form())->assertSessionHas('success', 'Không có thông tin nào thay đổi.');
        $this->assertSame(0, StayInfoLog::count());
    }

    public function test_e1_qd01_must_login_and_be_staff(): void
    {
        $this->get(route('host.stays.index'))->assertRedirect(route('login'));

        $guest = User::factory()->create(['role' => 'guest']);
        $this->actingAs($guest)->get(route('host.stays.show', $this->booking))->assertForbidden();
        $this->save($this->form(['phone' => '0999999999']), $guest)->assertForbidden();

        $this->assertSame('0912345678', $this->primary->fresh()->phone);
    }

    public function test_e2_stay_not_found(): void
    {
        $this->actingAs($this->receptionist)->get('/host/stays/999999')
            ->assertRedirect(route('host.stays.index'))
            ->assertSessionHas('error', 'Không tìm thấy thông tin lưu trú.');

        $this->actingAs($this->receptionist)->get(route('host.stays.index', ['q' => 'không ai']))
            ->assertSee('Không tìm thấy thông tin lưu trú phù hợp với &quot;không ai&quot;.', false);
    }

    public function test_e3_guest_not_checked_in_yet(): void
    {
        $upcoming = Booking::factory()->create(['booking_code' => 'BK-UPCOMING', 'status' => 'confirmed']);

        $this->actingAs($this->receptionist)->get(route('host.stays.show', $upcoming))
            ->assertRedirect(route('host.stays.index'))
            ->assertSessionHas('error', 'Khách của đặt phòng BK-UPCOMING chưa check-in, chưa có thông tin lưu trú để cập nhật.');

        $this->actingAs($this->receptionist)->put(route('host.stays.update', $upcoming), $this->form())
            ->assertSessionHas('error', 'Khách của đặt phòng BK-UPCOMING chưa check-in, chưa có thông tin lưu trú để cập nhật.');

        $this->assertSame(1, StayGuest::count());
    }

    public function test_qd02_after_check_out_is_view_only(): void
    {
        $this->booking->update(['status' => 'completed']);
        $message = 'Khách của đặt phòng BK-STAYINFO đã trả phòng. Thông tin lưu trú chỉ được xem, không cập nhật.';

        $this->actingAs($this->receptionist)->get(route('host.stays.show', $this->booking))
            ->assertOk()->assertSee($message)->assertDontSee('Cập nhật thông tin');
        $this->actingAs($this->receptionist)->get(route('host.stays.edit', $this->booking))
            ->assertSessionHas('error', $message);
        $this->save($this->form(['phone' => '0999999999']))->assertSessionHas('error', $message);

        $this->assertSame('0912345678', $this->primary->fresh()->phone);
        $this->actingAs($this->receptionist)->get(route('host.stays.index'))->assertDontSee('<td>BK-STAYINFO</td>', false);
    }

    public function test_e4_invalid_data(): void
    {
        $this->save($this->form(['document_number' => '123']))
            ->assertSessionHasErrors(['primary.document_number' => 'Số CCCD của người đứng tên phải gồm đúng 12 chữ số.']);
        $this->save($this->form(['phone' => 'abc', 'email' => 'khong-phai-email']))
            ->assertSessionHasErrors(['primary.phone', 'primary.email']);
        $this->save($this->form(['nationality' => 'Nhật Bản']))
            ->assertSessionHasErrors(['primary.nationality' => 'CCCD chỉ cấp cho công dân Việt Nam. Vui lòng kiểm tra lại quốc tịch hoặc loại giấy tờ của người đứng tên.']);
        $this->save($this->form([], [
            ['full_name' => 'Bé Na', 'date_of_birth' => '2018-01-10', 'document_type' => 'passport', 'document_number' => 'X', 'nationality' => 'Việt Nam'],
        ]))->assertSessionHasErrors(['companions.0.document_number' => 'Số hộ chiếu của người đi cùng #1 gồm 6-9 ký tự chữ và số.']);

        $this->assertSame('0912345678', $this->primary->fresh()->phone);
        $this->assertSame(0, StayInfoLog::count());
    }

    public function test_e5_missing_required_info(): void
    {
        $this->save($this->form(['full_name' => '', 'date_of_birth' => '']))
            ->assertSessionHasErrors([
                'primary.full_name' => 'Vui lòng nhập họ tên người đứng tên nhận phòng.',
                'primary.date_of_birth' => 'Vui lòng nhập ngày sinh người đứng tên.',
            ]);

        $this->save($this->form([], [
            ['full_name' => 'Bé Na', 'date_of_birth' => '', 'document_type' => '', 'document_number' => '', 'nationality' => 'Việt Nam'],
        ]))->assertSessionHasErrors(['companions.0.date_of_birth' => 'Vui lòng nhập ngày sinh người đi cùng.']);

        $this->save($this->form(['document_type' => 'passport']))
            ->assertSessionHasErrors(['primary.document_number' => 'Vui lòng nhập số giấy tờ tùy thân của người đứng tên (bắt buộc khi đổi loại giấy tờ).']);

        $this->assertSame('cccd', $this->primary->fresh()->document_type);
    }

    public function test_room_capacity_limits_number_of_companions(): void
    {
        $person = fn ($name) => ['full_name' => $name, 'date_of_birth' => '2000-01-01', 'document_type' => '', 'document_number' => '', 'nationality' => 'Việt Nam'];

        $this->save($this->form([], [$person('Khách Một'), $person('Khách Hai'), $person('Khách Ba')]))
            ->assertSessionHasErrors(['companions' => 'Phòng chỉ chứa tối đa 3 khách, không thể thêm quá 2 người đi cùng.']);

        $this->assertSame(1, StayGuest::count());
    }

    public function test_e6_cancel_keeps_old_data(): void
    {
        $this->actingAs($this->receptionist)->get(route('host.stays.edit', $this->booking))
            ->assertSee('href="'.route('host.stays.show', $this->booking).'" class="btn btn-light">Hủy</a>', false);

        $this->assertSame('0912345678', $this->primary->fresh()->phone);
    }

    public function test_e7_database_error_keeps_current_data(): void
    {
        StayInfoLog::creating(fn () => throw new \RuntimeException('DB down'));

        $this->save($this->form(['phone' => '0999999999']))->assertSessionHasErrors([
            'stay' => 'Cập nhật thông tin lưu trú thất bại do lỗi hệ thống. Dữ liệu hiện tại chưa thay đổi, vui lòng thử lại.',
        ]);

        $this->assertSame('0912345678', $this->primary->fresh()->phone);
    }

    public function test_qd04_cannot_change_booking_code_or_payments(): void
    {
        Payment::factory()->create(['booking_id' => $this->booking->id, 'status' => 'paid', 'deposit_amount' => 300000]);

        $this->save($this->form(['phone' => '0999999999']) + [
            'booking_code' => 'BK-HACKED00',
            'total_price' => 1,
            'status' => 'completed',
        ])->assertSessionHas('success');

        $booking = $this->booking->fresh();
        $this->assertSame(['BK-STAYINFO', 'checked_in'], [$booking->booking_code, $booking->status]);
        $this->assertSame(300000.0, $booking->paidAmount());
    }

    public function test_qd06_document_numbers_are_encrypted_masked_and_not_logged(): void
    {
        $this->save($this->form(['document_number' => '079200099999']))->assertSessionHas('success');

        $this->assertSame('079200099999', $this->primary->fresh()->document_number);
        $this->assertStringNotContainsString('079200099999', DB::table('stay_guests')->where('id', $this->primary->id)->value('document_number'));
        $this->assertStringNotContainsString('079200099999', StayInfoLog::sole()->summary);

        $this->actingAs($this->receptionist)->get(route('host.stays.show', $this->booking))
            ->assertSee('••••••••9999')->assertDontSee('079200099999');
        $this->actingAs($this->receptionist)->get(route('host.stays.edit', $this->booking))
            ->assertDontSee('079200099999');
    }

    public function test_booking_detail_links_to_stay_page(): void
    {
        $this->actingAs($this->receptionist)->get(route('host.bookings.show', $this->booking))
            ->assertSee(route('host.stays.show', $this->booking));
    }
}

<?php

namespace Tests\Feature\Booking;

use App\Models\Booking;
use App\Models\Payment;
use App\Models\Room;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithVnpay;
use Tests\TestCase;

class BookingManagementUseCaseTest extends TestCase
{
    use InteractsWithVnpay;
    use RefreshDatabase;

    private User $guest;

    private User $receptionist;

    private Booking $booking;

    protected function setUp(): void
    {
        parent::setUp();

        $this->guest = User::factory()->create(['role' => 'guest']);
        $this->receptionist = User::factory()->create(['role' => 'receptionist']);

        $room = Room::factory()->create(['room_name' => 'Phòng Hoa Sen', 'room_code' => 'P202', 'price' => 600000]);

        $this->booking = Booking::factory()->create([
            'booking_code' => 'BK-ABCD1234',
            'user_id' => $this->guest->id,
            'room_id' => $room->id,
            'check_in_date' => '2099-03-10',
            'check_out_date' => '2099-03-13',
            'guest_count' => 2,
            'contact_name' => 'Lê Văn C',
            'contact_phone' => '0987654321',
            'contact_email' => 'lvc@example.com',
            'room_price' => 600000,
            'total_price' => 1800000,
            'deposit_amount' => 540000,
            'status' => 'awaiting_deposit',
        ]);
    }

    public function test_a1_guest_must_log_in(): void
    {
        $this->get(route('guest.bookings.index'))->assertRedirect(route('login'));
        $this->get(route('guest.bookings.show', $this->booking))->assertRedirect(route('login'));
        $this->getJson(route('guest.bookings.status', $this->booking))->assertUnauthorized();
    }

    public function test_steps_1_to_3_qd02_guest_sees_only_own_bookings(): void
    {
        $other = Booking::factory()->create(['booking_code' => 'BK-OTHER999']);

        $this->actingAs($this->guest)->get(route('guest.bookings.index'))
            ->assertOk()
            ->assertSee('BK-ABCD1234')
            ->assertSee('Phòng Hoa Sen')
            ->assertSee('Chờ đặt cọc')
            ->assertSee(route('guest.bookings.show', $this->booking))
            ->assertDontSee($other->booking_code);
    }

    public function test_a2_guest_without_bookings_sees_empty_history_message(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'guest']))
            ->get(route('guest.bookings.index'))
            ->assertOk()
            ->assertSee('Bạn chưa có lịch sử đặt phòng');
    }

    public function test_steps_4_to_6_qd04_detail_shows_full_information(): void
    {
        $this->actingAs($this->guest)->get(route('guest.bookings.show', $this->booking))
            ->assertOk()
            ->assertSee('BK-ABCD1234')
            ->assertSee('Lê Văn C')
            ->assertSee('0987654321')
            ->assertSee('lvc@example.com')
            ->assertSee('Phòng Hoa Sen')
            ->assertSee('P202')
            ->assertSee('10/03/2099')
            ->assertSee('13/03/2099')
            ->assertSee('3 đêm')
            ->assertSee('600,000 VND x 3 đêm')
            ->assertSee('1.800.000 VND')
            ->assertSee('Tiền cọc (30%)')
            ->assertSee('540.000 VND')
            ->assertSee('Còn phải trả')
            ->assertSee('Chờ đặt cọc')
            ->assertSee('Vui lòng thanh toán tiền cọc');
    }

    public function test_a4_qd02_guest_cannot_view_someone_elses_booking(): void
    {
        $intruder = User::factory()->create(['role' => 'guest']);

        $this->actingAs($intruder)->get(route('guest.bookings.show', $this->booking))
            ->assertForbidden()
            ->assertSee('Bạn không có quyền xem phiếu đặt phòng này');

        $this->actingAs($intruder)->getJson(route('guest.bookings.status', $this->booking))->assertForbidden();
    }

    public function test_a4_walk_in_booking_without_account_is_not_visible_to_guests(): void
    {
        $walkIn = Booking::factory()->create(['user_id' => null, 'source' => Booking::SOURCE_WALK_IN]);

        $this->actingAs($this->guest)->get(route('guest.bookings.show', $walkIn))->assertForbidden();
    }

    public function test_step_8_status_version_changes_when_booking_is_updated(): void
    {
        $this->actingAs($this->guest)->get(route('guest.bookings.show', $this->booking))
            ->assertSee(json_encode(route('guest.bookings.status', $this->booking)), false)
            ->assertSee('booking-live-banner', false);

        $before = $this->getJson(route('guest.bookings.status', $this->booking))
            ->assertOk()
            ->assertJson(['status' => 'awaiting_deposit', 'status_label' => 'Chờ đặt cọc'])
            ->json('version');

        $this->assertSame($before, $this->getJson(route('guest.bookings.status', $this->booking))->json('version'));

        // Luồng mới: đơn chuyển "Đã xác nhận" khi VNPay báo thanh toán cọc thành công (không còn lễ tân duyệt minh chứng).
        $deposit = Payment::factory()->create(['booking_id' => $this->booking->id, 'status' => 'unpaid', 'amount' => 540000, 'gateway_txn_ref' => 'BK-ABCD1234-1']);
        $this->get(route('vnpay.ipn', $this->vnpayResult($deposit)))->assertJson(['RspCode' => '00']);

        $after = $this->actingAs($this->guest)->getJson(route('guest.bookings.status', $this->booking))
            ->assertJson(['status' => 'confirmed', 'status_label' => 'Đã xác nhận'])
            ->json('version');

        $this->assertNotSame($before, $after);
        $this->get(route('guest.bookings.show', $this->booking))->assertSee('Đã xác nhận');
    }

    public function test_a6_guest_list_load_error_shows_retry(): void
    {
        Booking::retrieved(fn () => throw new \RuntimeException('Mất kết nối CSDL'));

        $this->actingAs($this->guest)->get(route('guest.bookings.index'))
            ->assertStatus(503)
            ->assertSee('Không thể tải thông tin đặt phòng')
            ->assertSee('Thử lại')
            ->assertSee(route('guest.bookings.index'), false)
            ->assertDontSee('Mất kết nối CSDL');
    }

    public function test_a6_guest_detail_load_error_shows_retry(): void
    {
        Room::retrieved(fn () => throw new \RuntimeException('Mất kết nối CSDL'));

        $this->actingAs($this->guest)->get(route('guest.bookings.show', $this->booking))
            ->assertStatus(503)
            ->assertSee('Không thể tải thông tin đặt phòng')
            ->assertSee(route('guest.bookings.show', $this->booking), false);
    }

    public function test_qd03_receptionist_sees_all_bookings_with_correct_status_labels(): void
    {
        Booking::factory()->create(['booking_code' => 'BK-CHECKIN1', 'status' => 'checked_in']);
        Booking::factory()->create(['booking_code' => 'BK-WALKIN01', 'user_id' => null, 'contact_name' => 'Khách Vãng Lai', 'source' => Booking::SOURCE_WALK_IN]);

        $this->actingAs($this->receptionist)->get(route('host.bookings.index'))
            ->assertOk()
            ->assertSee('BK-ABCD1234')
            ->assertSee('BK-CHECKIN1')
            ->assertSee('BK-WALKIN01')
            ->assertSee('Khách Vãng Lai')
            ->assertSee('Chờ đặt cọc')
            ->assertSee('Đang lưu trú')
            ->assertSee('10/03/2099')
            ->assertSee('1,800,000 VND');
    }

    public function test_searching_exact_booking_code_opens_that_booking(): void
    {
        $this->actingAs($this->receptionist)
            ->get(route('host.bookings.index', ['q' => 'bk-abcd1234']))
            ->assertRedirect(route('host.bookings.show', $this->booking));
    }

    public function test_search_by_customer_phone_or_name(): void
    {
        $this->actingAs($this->receptionist)
            ->get(route('host.bookings.index', ['q' => '0987654321']))
            ->assertOk()
            ->assertSee('BK-ABCD1234');
    }

    public function test_a3_unknown_booking_code_shows_not_found_message(): void
    {
        $this->actingAs($this->receptionist)
            ->get(route('host.bookings.index', ['q' => 'BK-ZZZZ9999']))
            ->assertOk()
            ->assertSee('Không tìm thấy phiếu đặt phòng có mã &quot;BK-ZZZZ9999&quot;', false);

        $this->actingAs($this->receptionist)
            ->get(route('host.bookings.index', ['q' => 'không ai tên này']))
            ->assertSee('Không tìm thấy phiếu đặt phòng nào khớp với tiêu chí tìm kiếm.');
    }

    public function test_receptionist_detail_shows_full_information_and_live_update(): void
    {
        $this->actingAs($this->receptionist)->get(route('host.bookings.show', $this->booking))
            ->assertOk()
            ->assertSee('BK-ABCD1234')
            ->assertSee('Lê Văn C')
            ->assertSee('Phòng Hoa Sen')
            ->assertSee('3 đêm')
            ->assertSee('Còn phải trả')->assertSee('1.800.000 VND')
            ->assertSee('Chờ đặt cọc')
            ->assertSee(json_encode(route('host.bookings.status', $this->booking)), false);

        $this->getJson(route('host.bookings.status', $this->booking))
            ->assertOk()
            ->assertJsonStructure(['version', 'status', 'status_label']);
    }

    public function test_a5_guest_cannot_use_management_functions(): void
    {
        $this->actingAs($this->guest)->get(route('host.bookings.index'))
            ->assertForbidden()
            ->assertSee('Bạn không đủ quyền truy cập');

        $this->actingAs($this->guest)->get(route('host.bookings.show', $this->booking))->assertForbidden();
        $this->actingAs($this->guest)->post(route('host.bookings.cancel', $this->booking), ['reason' => 'Thử hủy'])->assertForbidden();
        $this->actingAs($this->guest)->getJson(route('host.bookings.status', $this->booking))->assertForbidden();
    }

    public function test_a6_receptionist_detail_load_error_shows_retry(): void
    {
        Room::retrieved(fn () => throw new \RuntimeException('Mất kết nối CSDL'));

        $this->actingAs($this->receptionist)->get(route('host.bookings.show', $this->booking))
            ->assertStatus(503)
            ->assertSee('Không thể tải thông tin đặt phòng')
            ->assertSee('Thử lại');
    }

    public function test_a6_receptionist_list_load_error_shows_retry(): void
    {
        Booking::retrieved(fn () => throw new \RuntimeException('Mất kết nối CSDL'));

        $this->actingAs($this->receptionist)->get(route('host.bookings.index'))
            ->assertStatus(503)
            ->assertSee('Không thể tải thông tin đặt phòng');
    }

    public function test_qd01_booking_codes_are_unique_in_database(): void
    {
        $this->expectException(UniqueConstraintViolationException::class);

        Booking::factory()->create(['booking_code' => 'BK-ABCD1234']);
    }
}

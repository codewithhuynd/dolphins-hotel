<?php

namespace Tests\Feature\Booking;

use App\Models\Booking;
use App\Models\HotelSetting;
use App\Models\Payment;
use App\Models\Room;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class WalkInBookingUseCaseTest extends TestCase
{
    use RefreshDatabase;

    private User $receptionist;

    private Room $room;

    protected function setUp(): void
    {
        parent::setUp();

        HotelSetting::create(['deposit_percent' => 30]);
        Cache::forget('hotel-setting:deposit_percent');

        $this->receptionist = User::factory()->create(['role' => 'receptionist', 'full_name' => 'Lễ Tân Mai']);
        $this->room = Room::factory()->create(['room_name' => 'Phòng Biển', 'room_code' => 'P101', 'price' => 500000, 'capacity' => 2]);
    }

    private function data(array $overrides = []): array
    {
        return array_merge([
            'room_id' => $this->room->id,
            'check_in_date' => now()->addDays(3)->toDateString(),
            'check_out_date' => now()->addDays(5)->toDateString(),
            'guest_count' => 2,
            'contact_name' => 'Trần Thị B',
            'contact_phone' => '0912 345 678',
            'contact_email' => '',
            'note' => 'Khách gọi điện đặt',
        ], $overrides);
    }

    private function submit(string $action, array $overrides = [], ?User $as = null)
    {
        return $this->actingAs($as ?? $this->receptionist)
            ->from(route('host.bookings.create'))
            ->post(route('host.bookings.store'), $this->data($overrides) + ['action' => $action]);
    }

    private function searchUrl(array $params = []): string
    {
        return route('host.bookings.create', array_merge([
            'check_in' => now()->addDays(3)->toDateString(),
            'check_out' => now()->addDays(5)->toDateString(),
            'guests' => 2,
        ], $params));
    }

    public function test_qd01_only_receptionist_and_host_can_take_direct_bookings(): void
    {
        $this->get(route('host.bookings.create'))->assertRedirect(route('login'));
        $this->post(route('host.bookings.store'), $this->data() + ['action' => 'confirm'])->assertRedirect(route('login'));

        $guest = User::factory()->create(['role' => 'guest']);
        $this->actingAs($guest)->get(route('host.bookings.create'))->assertForbidden();
        $this->actingAs($guest)->post(route('host.bookings.store'), $this->data() + ['action' => 'confirm'])->assertForbidden();

        $this->actingAs($this->receptionist)->get(route('host.bookings.create'))->assertOk()->assertSee('Tiếp nhận đặt phòng');
        $this->actingAs(User::factory()->create(['role' => 'host']))->get(route('host.bookings.create'))->assertOk();

        $this->assertSame(0, Booking::count());
    }

    public function test_steps_1_to_5_search_lists_only_available_rooms_with_enough_capacity(): void
    {
        $booked = Room::factory()->create(['room_name' => 'Phòng Đã Đặt', 'capacity' => 4]);
        Booking::factory()->create([
            'room_id' => $booked->id,
            'check_in_date' => now()->addDays(4)->toDateString(),
            'check_out_date' => now()->addDays(6)->toDateString(),
        ]);
        Room::factory()->create(['room_name' => 'Phòng Bảo Trì', 'capacity' => 4, 'status' => 'maintenance']);
        Room::factory()->create(['room_name' => 'Phòng Đơn Nhỏ', 'capacity' => 1]);

        $this->actingAs($this->receptionist)->get($this->searchUrl())
            ->assertOk()
            ->assertSee('Phòng Biển')
            ->assertSee('P101')
            ->assertSee('Tổng 1.000.000 VND')
            ->assertSee('Cọc 30%: 300.000 VND')
            ->assertDontSee('Phòng Đã Đặt')
            ->assertDontSee('Phòng Bảo Trì')
            ->assertDontSee('Phòng Đơn Nhỏ')
            ->assertSee('Tiếp tục: xem lại phiếu');
    }

    public function test_steps_6_to_8_review_shows_cost_and_saves_nothing(): void
    {
        $this->submit('review')
            ->assertOk()
            ->assertViewIs('host.bookings.walk-in-review')
            ->assertSee('Phòng Biển')
            ->assertSee('P101 · Tầng 1')
            ->assertSee('Trần Thị B')
            ->assertSee('0912345678')
            ->assertSee('500,000 VND x 2 đêm')
            ->assertSee('Tiền đặt cọc (30%)')
            ->assertSee('300,000 VND')
            ->assertSee('700,000 VND')
            ->assertSee('Khách chưa có tài khoản')
            ->assertSee('Chờ đặt cọc')
            ->assertSee('value="confirm"', false);

        $this->assertSame(0, Booking::count());
        $this->assertSame(0, Payment::count());
    }

    public function test_steps_9_to_11_confirm_creates_walk_in_booking_for_customer_without_account(): void
    {
        $response = $this->submit('confirm');

        $booking = Booking::sole();
        $response->assertRedirect(route('host.bookings.show', $booking))
            ->assertSessionHas('success', fn ($message) => str_contains($message, $booking->booking_code));

        $this->assertMatchesRegularExpression('/^BK-[A-Z0-9]{8}$/', $booking->booking_code);
        $this->assertNull($booking->user_id);
        $this->assertTrue($booking->isWalkIn());
        $this->assertSame($this->receptionist->id, $booking->created_by_user_id);
        $this->assertSame($this->receptionist->id, $booking->confirmed_by_user_id);
        $this->assertNotNull($booking->confirmed_at);
        $this->assertSame('awaiting_deposit', $booking->status);
        $this->assertSame('Trần Thị B', $booking->contact_name);
        $this->assertSame('0912345678', $booking->contact_phone);
        $this->assertNull($booking->contact_email);
        $this->assertSame(1000000.0, (float) $booking->total_price);
        $this->assertSame(300000.0, (float) $booking->deposit_amount);

        $deposit = Payment::sole();
        $this->assertSame('unpaid', $deposit->status);
        $this->assertSame(300000.0, $deposit->amount);
        $this->assertNotNull($deposit->deposit_deadline);

        $this->get(route('host.bookings.show', $booking))
            ->assertOk()
            ->assertSee($booking->booking_code)
            ->assertSee('Tại quầy / điện thoại')
            ->assertSee('Lễ Tân Mai')
            ->assertSee('Chưa có tài khoản');

        $this->get(route('host.bookings.index'))->assertOk()->assertSee('Trần Thị B')->assertSee('Tại quầy');
    }

    public function test_deposit_paid_at_counter_makes_booking_confirmed(): void
    {
        $this->submit('confirm', ['deposit_paid' => '1']);

        $booking = Booking::sole();
        $this->assertSame('confirmed', $booking->status);

        $deposit = Payment::sole();
        $this->assertSame('paid', $deposit->status);
        $this->assertNotNull($deposit->paid_at);
        // Phương thức nay nằm ở giao dịch tiền (payments không còn cột payment_method).
        $this->assertSame('cash', $deposit->transactions()->sole()->method);
        $this->assertSame(300000.0, $booking->paidAmount());
    }

    /** Màn duyệt minh chứng đã bỏ: lễ tân thu cọc sau tại trang "Thu tiền theo đặt phòng". */
    public function test_unpaid_walk_in_deposit_can_be_collected_later_at_counter(): void
    {
        $this->submit('confirm');
        $booking = Booking::sole();

        $this->post(route('host.payments.record.store', $booking), [
            'amount' => 300000,
            'method' => 'cash',
            'received_confirmed' => '1',
            'idempotency_key' => 'walk-in-later',
            'action' => 'confirm',
        ])->assertSessionHas('success');

        $this->assertSame('paid', Payment::sole()->status);

        $this->assertSame('confirmed', Booking::sole()->status);
        $this->get(route('host.payments.index'))->assertOk()->assertSee('Trần Thị B');
    }

    public function test_a5_email_of_existing_guest_account_links_booking_to_that_account(): void
    {
        $customer = User::factory()->create(['role' => 'guest', 'email' => 'khach@example.com', 'full_name' => 'Trần Thị B']);

        $this->submit('review', ['contact_email' => 'KHACH@example.com'])
            ->assertSee('phiếu sẽ được gắn vào tài khoản này');

        $this->submit('confirm', ['contact_email' => 'KHACH@example.com']);

        $booking = Booking::sole();
        $this->assertSame($customer->id, $booking->user_id);
        $this->assertSame(1, $customer->notifications()->count());

        $this->actingAs($customer)->get(route('guest.bookings.index'))->assertSee($booking->booking_code);
    }

    public function test_staff_email_is_not_linked_as_customer_account(): void
    {
        $this->submit('confirm', ['contact_email' => $this->receptionist->email]);

        $this->assertNull(Booking::sole()->user_id);
    }

    public function test_qd07_each_walk_in_booking_gets_unique_code(): void
    {
        $this->submit('confirm');
        $this->submit('confirm', ['check_in_date' => now()->addDays(10)->toDateString(), 'check_out_date' => now()->addDays(11)->toDateString()]);

        $this->assertCount(2, Booking::pluck('booking_code')->unique());
    }

    public function test_a1_missing_required_fields_are_all_reported(): void
    {
        $this->submit('review', ['room_id' => '', 'contact_name' => '', 'contact_phone' => ''])
            ->assertSessionHasErrors([
                'room_id' => 'Vui lòng chọn phòng cho khách.',
                'contact_name' => 'Vui lòng nhập họ tên khách hàng.',
                'contact_phone' => 'Vui lòng nhập số điện thoại khách hàng.',
            ]);

        $this->submit('review', ['contact_phone' => '12345', 'contact_email' => 'sai-email'])
            ->assertSessionHasErrors(['contact_phone', 'contact_email']);

        $this->assertSame(0, Booking::count());
    }

    public function test_a1_errors_are_listed_on_the_form(): void
    {
        $this->submit('review', ['contact_name' => '']);

        $this->get($this->searchUrl())->assertSee('Vui lòng nhập họ tên khách hàng.');
    }

    public function test_a2_qd02_check_out_not_after_check_in(): void
    {
        $message = 'Thời gian lưu trú không hợp lệ: ngày trả phòng phải sau ngày nhận phòng.';

        $this->submit('confirm', ['check_out_date' => now()->addDays(3)->toDateString()])
            ->assertSessionHasErrors(['check_out_date' => $message]);

        $this->actingAs($this->receptionist)
            ->get($this->searchUrl(['check_out' => now()->addDays(2)->toDateString()]))
            ->assertRedirect(route('host.bookings.create'))
            ->assertSessionHasErrors(['check_out' => $message]);

        $this->assertSame(0, Booking::count());
    }

    public function test_a3_qd03_guest_count_over_room_capacity(): void
    {
        $this->submit('confirm', ['guest_count' => 3])
            ->assertSessionHasErrors(['guest_count' => 'Phòng P101 (Phòng Biển) không đáp ứng số lượng khách: sức chứa tối đa 2 khách.']);

        $this->assertSame(0, Booking::count());
    }

    public function test_a4_qd04_room_already_booked_in_that_period(): void
    {
        Booking::factory()->create([
            'room_id' => $this->room->id,
            'check_in_date' => now()->addDays(4)->toDateString(),
            'check_out_date' => now()->addDays(6)->toDateString(),
            'status' => 'awaiting_deposit',
        ]);

        $message = 'Loại phòng Phòng Biển đã hết phòng trong khoảng thời gian này. Vui lòng chọn ngày khác hoặc loại phòng khác.';

        $this->submit('review')->assertSessionHasErrors(['room_id' => $message]);
        $this->submit('confirm')->assertSessionHasErrors(['room_id' => $message]);
        $this->assertSame(1, Booking::count());
    }

    public function test_a4_room_booked_online_while_receptionist_is_reviewing(): void
    {
        $this->submit('review')->assertOk();

        Booking::factory()->create([
            'room_id' => $this->room->id,
            'check_in_date' => now()->addDays(3)->toDateString(),
            'check_out_date' => now()->addDays(5)->toDateString(),
        ]);

        $this->submit('confirm')->assertSessionHasErrors('room_id');
        $this->assertSame(1, Booking::count());
        $this->assertSame(0, Payment::count());
    }

    public function test_qd05_maintenance_room_cannot_be_booked(): void
    {
        $this->room->update(['status' => 'maintenance']);

        $this->submit('confirm')
            ->assertSessionHasErrors(['room_id' => 'Loại phòng Phòng Biển đã hết phòng trong khoảng thời gian này. Vui lòng chọn ngày khác hoặc loại phòng khác.']);

        $this->assertSame(0, Booking::count());
    }

    public function test_a6_no_room_matches_request(): void
    {
        $this->actingAs($this->receptionist)->get($this->searchUrl(['guests' => 5]))
            ->assertOk()
            ->assertSee('Không có phòng nào đáp ứng yêu cầu')
            ->assertDontSee('Tiếp tục: xem lại phiếu');
    }

    public function test_edit_from_review_returns_to_form_with_input(): void
    {
        $this->submit('edit')
            ->assertRedirect($this->searchUrl())
            ->assertSessionHasInput('contact_name', 'Trần Thị B');

        $this->get($this->searchUrl())->assertSee('value="Trần Thị B"', false);
        $this->assertSame(0, Booking::count());
    }

    public function test_a7_save_error_leaves_no_booking_or_payment(): void
    {
        Payment::creating(fn () => throw new \RuntimeException('Mất kết nối CSDL'));

        $this->submit('confirm')
            ->assertSessionHasErrors(['room_id' => 'Tạo đặt phòng thất bại do lỗi hệ thống. Chưa có dữ liệu nào được lưu, vui lòng thử lại.'])
            ->assertSessionHasInput('contact_name', 'Trần Thị B');

        Payment::flushEventListeners();

        $this->assertSame(0, Booking::withTrashed()->count());
        $this->assertSame(0, Payment::count());
    }
}

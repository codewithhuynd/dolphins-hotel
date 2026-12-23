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

class BookingUseCaseTest extends TestCase
{
    use RefreshDatabase;

    private User $guest;

    private Room $room;

    protected function setUp(): void
    {
        parent::setUp();

        HotelSetting::create(['deposit_percent' => 30]);
        Cache::forget('hotel-setting:deposit_percent');

        $this->guest = User::factory()->create(['full_name' => 'Nguyễn Văn A', 'phone' => '0901234567']);
        $this->room = Room::factory()->create(['room_name' => 'Phòng Biển', 'price' => 500000, 'capacity' => 2]);
    }

    private function data(array $overrides = []): array
    {
        return array_merge([
            'check_in_date' => now()->addDays(3)->toDateString(),
            'check_out_date' => now()->addDays(5)->toDateString(),
            'guest_count' => 2,
            'contact_name' => 'Nguyễn Văn A',
            'contact_phone' => '0901 234 567',
            'contact_email' => 'khach@example.com',
            'note' => 'Phòng tầng cao',
        ], $overrides);
    }

    private function submit(string $action, array $overrides = [])
    {
        return $this->actingAs($this->guest)
            ->from(route('guest.bookings.create', $this->room->roomType))
            ->post(route('guest.bookings.store', $this->room->roomType), $this->data($overrides) + ['action' => $action]);
    }

    public function test_steps_1_2_booking_form_is_prefilled_from_search_and_profile(): void
    {
        $this->actingAs($this->guest)
            ->get(route('guest.bookings.create', ['roomType' => $this->room->roomType, 'check_in' => '2099-01-10', 'check_out' => '2099-01-12', 'guests' => 2]))
            ->assertOk()
            ->assertSee('value="2099-01-10"', false)
            ->assertSee('value="2"', false)
            ->assertSee('value="0901234567"', false)
            ->assertSee('Tiền cọc (30%)')
            ->assertSee('Tiếp tục: xem lại đặt phòng');
    }

    public function test_steps_5_to_8_review_page_shows_cost_and_creates_nothing(): void
    {
        $this->submit('review')
            ->assertOk()
            ->assertViewIs('guest.bookings.review')
            ->assertSee('Xem lại đặt phòng')
            ->assertSee('500,000 VND x 2 đêm')
            ->assertSee('1,000,000 VND')
            ->assertSee('Tiền đặt cọc (30%)')
            ->assertSee('300,000 VND')
            ->assertSee('700,000 VND')
            ->assertSee('VNPay')
            ->assertSee('Đặt phòng và thanh toán')
            ->assertSee('value="confirm"', false);

        $this->assertSame(0, Booking::count());
    }

    /** Luồng mới: bấm "Đặt phòng và thanh toán" tạo đơn Chờ đặt cọc + khoản cọc rồi chuyển sang VNPay (không còn "Chờ xác nhận"). */
    public function test_steps_9_to_11_confirm_creates_awaiting_deposit_booking_and_goes_to_vnpay(): void
    {
        $response = $this->submit('confirm');

        $booking = Booking::sole();
        $response->assertRedirectContains(config('vnpay.url'))
            ->assertRedirectContains('vnp_TxnRef='.$booking->booking_code.'-1');

        $this->assertMatchesRegularExpression('/^BK-[A-Z0-9]{8}$/', $booking->booking_code);
        $this->assertSame('awaiting_deposit', $booking->status);
        $this->assertNull($booking->room_id);
        $this->assertSame(1000000.0, (float) $booking->total_price);
        $this->assertSame(300000.0, (float) $booking->deposit_amount);
        $this->assertSame('0901234567', $booking->contact_phone);
        $this->assertSame($this->guest->id, $booking->user_id);
        $this->assertSame(300000.0, Payment::sole()->amount);

        $this->get(route('guest.bookings.show', $booking))->assertSee($booking->booking_code);
    }

    public function test_qd07_each_booking_gets_a_different_code(): void
    {
        $this->submit('confirm');
        $this->submit('confirm', ['check_in_date' => now()->addDays(10)->toDateString(), 'check_out_date' => now()->addDays(11)->toDateString()]);

        $codes = Booking::pluck('booking_code');
        $this->assertCount(2, $codes->unique());
    }

    public function test_price_is_taken_from_database_not_from_form(): void
    {
        $this->submit('confirm', ['room_price' => 1, 'total_price' => 1, 'deposit_amount' => 0]);

        $this->assertSame(1000000.0, (float) Booking::sole()->total_price);
    }

    public function test_a1_qd01_must_log_in_and_verify_email(): void
    {
        $this->get(route('guest.bookings.create', $this->room->roomType))->assertRedirect(route('login'));
        $this->post(route('guest.bookings.store', $this->room->roomType), $this->data() + ['action' => 'confirm'])
            ->assertRedirect(route('login'));

        $unverified = User::factory()->unverified()->create();
        $this->actingAs($unverified)->get(route('guest.bookings.create', $this->room->roomType))
            ->assertRedirect(route('verification.notice'));

        $this->assertSame(0, Booking::count());
    }

    public function test_a2_qd02_check_out_not_after_check_in_is_rejected(): void
    {
        $this->submit('review', ['check_out_date' => now()->addDays(3)->toDateString()])
            ->assertSessionHasErrors(['check_out_date' => 'Thời gian lưu trú không hợp lệ: ngày trả phòng phải sau ngày nhận phòng.']);
    }

    public function test_a3_qd03_too_many_guests_is_rejected(): void
    {
        $this->submit('confirm', ['guest_count' => 3])
            ->assertSessionHasErrors(['guest_count' => 'Số lượng khách vượt quá sức chứa của loại phòng (tối đa 2 khách).']);

        $this->assertSame(0, Booking::count());
    }

    public function test_invalid_contact_phone_is_rejected(): void
    {
        $this->submit('review', ['contact_phone' => '12345'])->assertSessionHasErrors('contact_phone');
    }

    public function test_a4_qd04_room_already_booked_is_rejected_with_message_on_form(): void
    {
        Booking::factory()->create([
            'room_id' => $this->room->id,
            'check_in_date' => now()->addDays(4)->toDateString(),
            'check_out_date' => now()->addDays(6)->toDateString(),
            'status' => 'awaiting_deposit',
        ]);

        $message = 'Loại phòng Phòng Biển đã hết phòng trong khoảng thời gian này. Vui lòng chọn ngày khác hoặc loại phòng khác.';

        $this->submit('review')->assertSessionHasErrors(['room' => $message]);
        $this->submit('confirm')->assertSessionHasErrors(['room' => $message]);
        $this->assertSame(1, Booking::count());

        $this->get(route('guest.bookings.create', $this->room->roomType))
            ->assertSee($message)
            ->assertSee('Tìm phòng khác còn trống');
    }

    public function test_a4_someone_else_books_while_guest_is_reviewing(): void
    {
        $this->submit('review')->assertOk();

        Booking::factory()->create([
            'room_id' => $this->room->id,
            'check_in_date' => now()->addDays(3)->toDateString(),
            'check_out_date' => now()->addDays(5)->toDateString(),
            'status' => 'awaiting_deposit',
        ]);

        $this->submit('confirm')->assertSessionHasErrors('room');
        $this->assertSame(1, Booking::count());
    }

    public function test_a5_qd05_maintenance_room_cannot_be_booked(): void
    {
        $this->room->update(['status' => 'maintenance']);

        $this->actingAs($this->guest)->get(route('guest.bookings.create', $this->room->roomType))
            ->assertRedirect(route('room-types.show', $this->room->roomType));

        // Phòng duy nhất của loại đang bảo trì nên loại phòng không còn chỗ (QĐ03).
        $this->submit('confirm')
            ->assertSessionHasErrors(['room' => 'Loại phòng Phòng Biển đã hết phòng trong khoảng thời gian này. Vui lòng chọn ngày khác hoặc loại phòng khác.']);

        $this->assertSame(0, Booking::count());
    }

    public function test_a6_edit_from_review_returns_to_form_with_data_and_creates_nothing(): void
    {
        $this->submit('edit')
            ->assertRedirect(route('guest.bookings.create', [
                'roomType' => $this->room->roomType,
                'check_in' => now()->addDays(3)->toDateString(),
                'check_out' => now()->addDays(5)->toDateString(),
            ]))
            ->assertSessionHasInput('note', 'Phòng tầng cao');

        $this->assertSame(0, Booking::count());
    }

    public function test_a6_submitting_without_confirm_never_creates_booking(): void
    {
        $this->actingAs($this->guest)->post(route('guest.bookings.store', $this->room->roomType), $this->data())->assertOk();
        $this->submit('anything-else')->assertOk();

        $this->assertSame(0, Booking::count());
    }

    public function test_a7_save_error_shows_failure_and_leaves_no_booking(): void
    {
        Booking::creating(fn () => throw new \RuntimeException('Mất kết nối CSDL'));

        $this->submit('confirm')
            ->assertSessionHasErrors(['room' => 'Đặt phòng thất bại do lỗi hệ thống. Chưa có đặt phòng nào được tạo, vui lòng thử lại.'])
            ->assertSessionHasInput('contact_name', 'Nguyễn Văn A');

        Booking::flushEventListeners();
        $this->assertSame(0, Booking::count());
    }

    public function test_staff_cannot_book_with_staff_account(): void
    {
        $receptionist = User::factory()->create(['role' => 'receptionist']);

        $this->actingAs($receptionist)->get(route('guest.bookings.create', $this->room->roomType))->assertForbidden();
    }
}

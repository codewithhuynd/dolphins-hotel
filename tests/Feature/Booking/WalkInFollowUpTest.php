<?php

namespace Tests\Feature\Booking;

use App\Mail\BookingConfirmedMail;
use App\Models\Booking;
use App\Models\HotelSetting;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\Room;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class WalkInFollowUpTest extends TestCase
{
    use RefreshDatabase;

    private User $receptionist;

    private Room $room;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-12-14 10:00:00');
        Mail::fake();

        HotelSetting::create(['deposit_percent' => 30]);
        Cache::forget('hotel-setting:deposit_percent');

        $this->receptionist = User::factory()->create(['role' => 'receptionist']);
        $this->room = Room::factory()->create(['room_name' => 'Phòng Biển', 'price' => 500000, 'capacity' => 2]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function walkIn(array $overrides = [], string $action = 'confirm')
    {
        return $this->actingAs($this->receptionist)
            ->from(route('host.bookings.create'))
            ->post(route('host.bookings.store'), array_merge([
                'room_id' => $this->room->id,
                'check_in_date' => '2026-12-24',
                'check_out_date' => '2026-12-26',
                'guest_count' => 2,
                'contact_name' => 'Trần Thị B',
                'contact_phone' => '0912345678',
                'contact_email' => 'tranb@example.com',
                'action' => $action,
            ], $overrides));
    }

    public function test_a_walk_in_without_account_gets_email_with_deposit_info_and_lookup_link(): void
    {
        $this->walkIn()->assertSessionHas('success', fn ($message) => str_contains($message, 'Đã gửi email xác nhận cho khách.'));

        $booking = Booking::sole();

        Mail::assertSent(BookingConfirmedMail::class, function (BookingConfirmedMail $mail) use ($booking) {
            $mail->assertSeeInHtml($booking->booking_code)
                ->assertSeeInHtml('300.000 VND')
                ->assertSeeInHtml('10:00 15/12/2026')
                ->assertSeeInHtml(e(route('booking-lookup.show', ['code' => $booking->booking_code])), false)
                ->assertSeeInHtml('đặt cọc tại quầy lễ tân hoặc chuyển khoản')
                ->assertDontSeeInHtml('Thanh toán tiền cọc</a>');

            return $mail->hasTo('tranb@example.com')
                && $mail->envelope()->subject === 'Đặt phòng '.$booking->booking_code.' đã được xác nhận - vui lòng đặt cọc';
        });
    }

    public function test_a_deposit_paid_at_counter_email_says_deposit_received(): void
    {
        $this->walkIn(['deposit_paid' => '1']);

        $booking = Booking::sole();

        Mail::assertSent(BookingConfirmedMail::class, function (BookingConfirmedMail $mail) use ($booking) {
            $mail->assertSeeInHtml('đã nhận tiền cọc')
                ->assertSeeInHtml('300.000 VND (đã nhận)')
                ->assertSeeInHtml('700.000 VND (khi trả phòng)')
                ->assertDontSeeInHtml('Hạn chót đặt cọc');

            return $mail->envelope()->subject === 'Đặt phòng '.$booking->booking_code.' đã được xác nhận - đã nhận tiền cọc';
        });
    }

    public function test_a_customer_with_account_gets_email_with_online_payment_link(): void
    {
        $customer = User::factory()->create(['role' => 'guest', 'email' => 'tranb@example.com']);

        $this->walkIn();

        // Thông tin cọc nay nằm ở trang chi tiết đơn (trang "thanh toán/gửi minh chứng" riêng đã bỏ).
        $booking = Booking::sole();
        Mail::assertSent(BookingConfirmedMail::class, function (BookingConfirmedMail $mail) use ($customer, $booking) {
            $mail->assertSeeInHtml(route('guest.bookings.show', $booking));

            return $mail->hasTo($customer->email);
        });
    }

    public function test_a_no_email_no_mail_and_receptionist_is_reminded_to_give_code(): void
    {
        $this->walkIn(['contact_email' => ''], 'review')
            ->assertSee('Không có email: hãy đọc <strong>mã đặt phòng</strong> cho khách', false);

        $this->walkIn(['contact_email' => ''])
            ->assertSessionHas('success', fn ($message) => ! str_contains($message, 'email') && str_contains($message, 'Tra cứu đặt phòng'));

        Mail::assertNothingSent();
    }

    public function test_a_mail_failure_keeps_booking(): void
    {
        Mail::shouldReceive('to')->andThrow(new \RuntimeException('SMTP lỗi'));

        $this->walkIn()->assertSessionHas('success', fn ($message) => str_contains($message, 'Lưu ý: chưa gửi được email cho khách.'));

        $this->assertSame(1, Booking::count());
    }

    public function test_c_default_deadline_is_24_hours(): void
    {
        $this->walkIn();

        $this->assertTrue(Payment::sole()->deposit_deadline->equalTo(now()->addHours(24)));
    }

    public function test_c_receptionist_can_choose_longer_deadline(): void
    {
        $this->walkIn(['deposit_deadline_hours' => 72], 'review')
            ->assertSee('<strong>3 ngày</strong>', false)
            ->assertSee('trước 10:00 17/12/2026')
            ->assertSee('name="deposit_deadline_hours" value="72"', false);

        $this->walkIn(['deposit_deadline_hours' => 72]);

        $this->assertTrue(Payment::sole()->deposit_deadline->equalTo(now()->addHours(72)));
        Mail::assertSent(BookingConfirmedMail::class, fn ($mail) => $mail->assertSeeInHtml('10:00 17/12/2026') !== null);
    }

    public function test_c_deadline_cannot_go_past_check_in_day(): void
    {
        $this->walkIn(['deposit_deadline_hours' => 168, 'check_in_date' => '2026-12-17', 'check_out_date' => '2026-12-18'])
            ->assertSessionHasErrors(['deposit_deadline_hours' => 'Hạn đặt cọc 7 ngày vượt quá ngày nhận phòng (17/12/2026). Vui lòng chọn hạn ngắn hơn.']);

        $this->assertSame(0, Booking::count());

        $this->walkIn(['deposit_deadline_hours' => 168])->assertSessionHas('success');
        $this->assertTrue(Payment::sole()->deposit_deadline->equalTo(now()->addDays(7)));
    }

    public function test_c_only_configured_options_are_allowed(): void
    {
        $this->walkIn(['deposit_deadline_hours' => 1000])
            ->assertSessionHasErrors(['deposit_deadline_hours' => 'Hạn đặt cọc không hợp lệ, vui lòng chọn trong danh sách.']);
    }

    public function test_c_deadline_ignored_when_deposit_paid_at_counter(): void
    {
        $this->walkIn(['deposit_paid' => '1', 'deposit_deadline_hours' => 168, 'check_in_date' => '2026-12-15', 'check_out_date' => '2026-12-16'])
            ->assertSessionHas('success');

        $this->assertNull(Payment::sole()->deposit_deadline);
    }

    public function test_c_form_offers_deadline_options(): void
    {
        $this->actingAs($this->receptionist)
            ->get(route('host.bookings.create', ['check_in' => '2026-12-24', 'check_out' => '2026-12-26', 'guests' => 2]))
            ->assertSee('24 giờ (mặc định)')
            ->assertSee('48 giờ')->assertSee('3 ngày')
            ->assertSee('7 ngày');
    }

    private function bookingForLookup(array $overrides = []): Booking
    {
        $this->walkIn(array_merge(['contact_phone' => '0912 345 678'], $overrides));

        return Booking::sole();
    }

    public function test_b_lookup_page_is_public_and_linked_from_navbar(): void
    {
        $this->get(route('booking-lookup.show'))->assertOk()->assertSee('Tra cứu đặt phòng');
        $this->get(route('rooms.index'))->assertSee(route('booking-lookup.show'));
        $this->get(route('booking-lookup.show', ['code' => 'bk-abc12345']))->assertSee('value="BK-ABC12345"', false);
    }

    public function test_b_correct_code_and_phone_shows_status_and_amount_due(): void
    {
        PaymentMethod::create(['name' => 'VCB', 'type' => 'bank_transfer', 'bank_name' => 'Vietcombank', 'account_name' => 'KHACH SAN DOLPHINS', 'account_number' => '0123456789', 'is_active' => true]);
        $booking = $this->bookingForLookup();
        auth()->logout();

        $this->post(route('booking-lookup.search'), ['booking_code' => strtolower($booking->booking_code), 'phone' => '+84 912 345 678'])
            ->assertRedirect(route('booking-lookup.show'));

        $this->followingRedirects()
            ->post(route('booking-lookup.search'), ['booking_code' => $booking->booking_code, 'phone' => '0912345678'])
            ->assertOk()
            ->assertSee($booking->booking_code)
            ->assertSee('Chờ đặt cọc')
            ->assertSee('Phòng Biển')
            ->assertSee('24/12/2026')
            ->assertSee('1,000,000 VND')
            ->assertSee('Còn phải thanh toán')
            ->assertSee('10:00 15/12/2026')
            ->assertSee('Vietcombank')
            ->assertSee('0123456789')
            ->assertSee('Nội dung chuyển khoản')
            ->assertDontSee('tranb@example.com');
    }

    public function test_b_wrong_phone_or_code_gives_same_message(): void
    {
        $booking = $this->bookingForLookup();
        auth()->logout();
        $message = 'Không tìm thấy đặt phòng khớp với mã và số điện thoại đã nhập. Vui lòng kiểm tra lại.';

        $this->post(route('booking-lookup.search'), ['booking_code' => $booking->booking_code, 'phone' => '0999999999'])
            ->assertSessionHasErrors(['booking_code' => $message]);

        $this->post(route('booking-lookup.search'), ['booking_code' => 'BK-KHONGCO1', 'phone' => '0912345678'])
            ->assertSessionHasErrors(['booking_code' => $message]);

        $this->post(route('booking-lookup.search'), [])->assertSessionHasErrors(['booking_code', 'phone']);
    }

    public function test_b_result_is_shown_only_once(): void
    {
        $booking = $this->bookingForLookup();
        auth()->logout();

        $this->followingRedirects()
            ->post(route('booking-lookup.search'), ['booking_code' => $booking->booking_code, 'phone' => '0912345678'])
            ->assertSee('Còn phải thanh toán');

        $this->get(route('booking-lookup.show'))->assertDontSee('Còn phải thanh toán');
    }

    public function test_b_lookup_reflects_payments_recorded_by_receptionist(): void
    {
        $booking = $this->bookingForLookup(['deposit_paid' => '1']);
        auth()->logout();

        $this->followingRedirects()
            ->post(route('booking-lookup.search'), ['booking_code' => $booking->booking_code, 'phone' => '0912345678'])
            ->assertSee('Đã xác nhận')
            ->assertSee('300,000 VND')
            ->assertSee('700,000 VND')
            ->assertDontSee('Cách đặt cọc');
    }

    public function test_b_lookup_is_rate_limited(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->post(route('booking-lookup.search'), ['booking_code' => 'BK-TRY'.$i, 'phone' => '0900000000']);
        }

        $this->post(route('booking-lookup.search'), ['booking_code' => 'BK-TRY99', 'phone' => '0900000000'])
            ->assertStatus(429);
    }
}

<?php

namespace Tests\Feature\Booking;

use App\Mail\BookingConfirmedMail;
use App\Models\Booking;
use App\Models\Payment;
use App\Models\PaymentTransaction;
use App\Models\Room;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Tests\Concerns\InteractsWithVnpay;
use Tests\TestCase;

/**
 * UC "Xác nhận đặt phòng" theo luồng mới.
 *
 * Trước đây lễ tân bấm "Xác nhận" cho đơn "Chờ xác nhận", rồi khách mới đặt cọc. Theo nhận xét của giảng viên,
 * bước này đã bỏ: đơn được XÁC NHẬN TỰ ĐỘNG khi VNPay báo thanh toán cọc thành công. Các kiểm tra trước khi
 * xác nhận (ngày, sức chứa, trùng lịch, bảo trì) nay chạy ngay lúc khách giữ chỗ (QĐ01/QĐ03, xem BookingUseCaseTest).
 * Mỗi test dưới đây thay cho một test cũ cùng mã bước/ngoại lệ.
 */
class BookingConfirmationUseCaseTest extends TestCase
{
    use InteractsWithVnpay;
    use RefreshDatabase;

    private User $guest;

    private User $receptionist;

    private Room $room;

    private Booking $booking;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-12-13 09:00:00');
        Mail::fake();

        $this->guest = User::factory()->create(['role' => 'guest', 'email' => 'khach@example.com']);
        $this->receptionist = User::factory()->create(['role' => 'receptionist', 'full_name' => 'Lễ Tân Mai']);
        $this->room = Room::factory()->create(['room_name' => 'Phòng Biển', 'capacity' => 2]);

        $this->booking = $this->awaitingDepositBooking([
            'booking_code' => 'BK-HOLD0001',
            'user_id' => $this->guest->id,
            'room_type_id' => $this->room->room_type_id,
            'check_in_date' => '2026-12-20',
            'check_out_date' => '2026-12-22',
            'guest_count' => 2,
            'total_price' => 1000000,
            'deposit_amount' => 300000,
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function payByVnpay(array $overrides = [])
    {
        return $this->get(route('vnpay.ipn', $this->vnpayResult($this->booking->depositPayment, $overrides)));
    }

    /** Thay test_qd01_only_staff_can_confirm: không ai (kể cả lễ tân, chủ) xác nhận tay được nữa. */
    public function test_qd01_nobody_confirms_manually_anymore(): void
    {
        $this->assertFalse(Route::has('host.bookings.confirm'));

        foreach ([$this->guest, $this->receptionist, User::factory()->create(['role' => 'host'])] as $user) {
            $this->actingAs($user)->post('/host/bookings/'.$this->booking->id.'/confirm')->assertNotFound();
        }

        $this->assertSame('awaiting_deposit', $this->booking->fresh()->status);
    }

    /** Thay test_step_2_list_offers_pending_filter_with_count: danh sách không còn lọc "Chờ xác nhận". */
    public function test_step_2_list_has_no_pending_filter(): void
    {
        $this->actingAs($this->receptionist)->get(route('host.bookings.index'))
            ->assertOk()
            ->assertDontSee('Chờ xác nhận')
            ->assertSee('Chờ đặt cọc');

        $this->get(route('host.bookings.index', ['status' => 'pending']))->assertSessionHasErrors('status');
    }

    /** Thay test_steps_4_5_detail_shows_precheck_passed: trang chi tiết hiện tình trạng cọc thay cho bảng kiểm tra trước xác nhận. */
    public function test_steps_4_5_detail_shows_deposit_status_instead_of_confirm_button(): void
    {
        $this->actingAs($this->receptionist)->get(route('host.bookings.show', $this->booking))
            ->assertOk()
            ->assertSee('Trạng thái cọc')
            ->assertSee('Chưa thanh toán')
            ->assertDontSee('Xác nhận đặt phòng')
            ->assertDontSee('Kiểm tra trước khi xác nhận');
    }

    /** Thay test_steps_7_to_11: thanh toán cọc thành công -> "Đã xác nhận", báo khách và báo lễ tân xếp phòng. */
    public function test_steps_7_to_11_vnpay_payment_confirms_and_notifies(): void
    {
        $this->payByVnpay()->assertJson(['RspCode' => '00']);

        $booking = $this->booking->fresh();
        $this->assertSame('confirmed', $booking->status);
        $this->assertTrue($booking->confirmed_at->equalTo(now()));
        $this->assertNull($booking->confirmed_by_user_id, 'Đơn do hệ thống tự xác nhận, không gắn nhân viên.');
        $this->assertNull($booking->room_id, 'Xác nhận không tự xếp phòng; lễ tân xếp sau.');

        $this->assertSame('Đặt phòng đã được xác nhận', $this->guest->notifications()->first()->data['title']);
        $this->assertSame('Đơn mới cần xếp phòng', $this->receptionist->notifications()->first()->data['title']);
    }

    /** Thay test_confirmation_email_contains_deposit_amount_and_deadline: email gửi sau khi đã nhận cọc. */
    public function test_confirmation_email_says_deposit_received(): void
    {
        $this->payByVnpay();

        Mail::assertSent(BookingConfirmedMail::class, function (BookingConfirmedMail $mail) {
            $mail->assertSeeInHtml('BK-HOLD0001')
                ->assertSeeInHtml('300.000 VND (đã nhận)')
                ->assertSeeInHtml('700.000 VND (khi trả phòng)');

            return $mail->hasTo('khach@example.com')
                && $mail->envelope()->subject === 'Đặt phòng BK-HOLD0001 đã được xác nhận - đã nhận tiền cọc';
        });
    }

    /** Thay test_a1_qd02: đơn đã hủy (quá hạn) không được mở lại khi tiền về muộn. */
    public function test_a1_cancelled_booking_is_not_reopened_by_late_payment(): void
    {
        $this->travel(16)->minutes();
        $this->artisan('payments:expire-deposits');

        $this->payByVnpay()->assertJson(['RspCode' => '00']);

        $this->assertSame('cancelled', $this->booking->fresh()->status);
    }

    /** Thay test_a1_confirming_twice_does_not_create_second_deposit: VNPay gọi lặp không tạo giao dịch thứ hai. */
    public function test_a1_repeated_callback_does_not_create_second_transaction(): void
    {
        $this->payByVnpay()->assertJson(['RspCode' => '00']);
        $this->payByVnpay()->assertJson(['RspCode' => '02']);

        $this->assertSame(1, PaymentTransaction::count());
        $this->assertSame(1, Payment::count());
    }

    /** Thay test_a2_check_in_date_in_the_past_is_rejected: kiểm tra ngày chạy khi giữ chỗ. */
    public function test_a2_past_check_in_date_cannot_be_held(): void
    {
        $this->actingAs($this->guest)->post(route('guest.bookings.store', $this->room->roomType), [
            'check_in_date' => '2026-12-12', 'check_out_date' => '2026-12-14', 'guest_count' => 1,
            'contact_name' => 'Khách', 'contact_phone' => '0900000000', 'action' => 'confirm',
        ])->assertSessionHasErrors('check_in_date');

        $this->assertSame(1, Booking::count());
    }

    /** Thay test_a3_qd03_overlapping_booking_is_rejected: đơn đang giữ chỗ chiếm chỗ của loại phòng. */
    public function test_a3_qd03_hold_blocks_overlapping_booking_of_same_type(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'guest']))->post(route('guest.bookings.store', $this->room->roomType), [
            'check_in_date' => '2026-12-21', 'check_out_date' => '2026-12-23', 'guest_count' => 1,
            'contact_name' => 'Khách khác', 'contact_phone' => '0900000001', 'action' => 'confirm',
        ])->assertSessionHasErrors(['room' => 'Loại phòng Phòng Biển đã hết phòng trong khoảng thời gian này. Vui lòng chọn ngày khác hoặc loại phòng khác.']);
    }

    /** Thay test_a3_cancelled_or_adjacent_bookings_do_not_block_confirmation. */
    public function test_a3_cancelled_or_adjacent_bookings_do_not_block(): void
    {
        $type = $this->room->roomType;

        $this->assertSame(1, $type->availableCount('2026-12-22', '2026-12-24'), 'Ngày trả phòng của đơn trước là ngày nhận của đơn sau.');

        $this->booking->update(['status' => 'cancelled']);
        $this->assertSame(1, $type->availableCount('2026-12-20', '2026-12-22'));
    }

    /** Thay test_a6_mail_failure_still_keeps_confirmation. */
    public function test_a6_mail_failure_still_keeps_confirmation(): void
    {
        Mail::shouldReceive('to')->andThrow(new \RuntimeException('SMTP lỗi'));

        $this->payByVnpay()->assertJson(['RspCode' => '00']);

        $this->assertSame('confirmed', $this->booking->fresh()->status);
    }

    /** Thay test_a7_database_error_keeps_previous_state: lỗi khi ghi nhận thì không đổi gì, IPN trả 99 để VNPay gọi lại. */
    public function test_a7_database_error_keeps_previous_state(): void
    {
        PaymentTransaction::creating(fn () => throw new \RuntimeException('Mất kết nối CSDL'));

        $this->payByVnpay()->assertExactJson(['RspCode' => '99', 'Message' => 'Unknow error']);

        PaymentTransaction::flushEventListeners();
        $this->assertSame('awaiting_deposit', $this->booking->fresh()->status);
        $this->assertSame('unpaid', $this->booking->depositPayment->fresh()->status);
    }

    /** Thay test_qd06_deadline_follows_hotel_policy_setting: thời gian giữ chỗ online theo cấu hình. */
    public function test_qd06_hold_time_follows_hotel_config(): void
    {
        config(['hotel.online_payment_hold_minutes' => 30]);
        $guest = User::factory()->create(['role' => 'guest']);
        Room::factory()->ofType($this->room->roomType)->create();

        $this->actingAs($guest)->post(route('guest.bookings.store', $this->room->roomType), [
            'check_in_date' => '2026-12-20', 'check_out_date' => '2026-12-21', 'guest_count' => 1,
            'contact_name' => 'Khách', 'contact_phone' => '0900000002', 'action' => 'confirm',
        ]);

        $this->assertTrue(Booking::where('user_id', $guest->id)->sole()->depositPayment->deposit_deadline->equalTo(now()->addMinutes(30)));
    }
}

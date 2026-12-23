<?php

namespace Tests\Feature\Booking;

use App\Mail\BookingConfirmedMail;
use App\Models\Booking;
use App\Models\Payment;
use App\Models\Room;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class BookingConfirmationUseCaseTest extends TestCase
{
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

        $this->booking = Booking::factory()->create([
            'booking_code' => 'BK-PENDING1',
            'user_id' => $this->guest->id,
            'room_id' => $this->room->id,
            'check_in_date' => '2026-12-20',
            'check_out_date' => '2026-12-22',
            'guest_count' => 2,
            'total_price' => 1000000,
            'deposit_amount' => 300000,
            'status' => 'pending',
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function confirm(?User $as = null)
    {
        return $this->actingAs($as ?? $this->receptionist)
            ->from(route('host.bookings.show', $this->booking))
            ->post(route('host.bookings.confirm', $this->booking));
    }

    private function otherBooking(array $attributes): Booking
    {
        return Booking::factory()->create(array_merge([
            'booking_code' => 'BK-OTHER001',
            'room_id' => $this->room->id,
            'check_in_date' => '2026-12-21',
            'check_out_date' => '2026-12-23',
            'status' => 'awaiting_deposit',
        ], $attributes));
    }

    public function test_qd01_only_staff_can_confirm(): void
    {
        $this->post(route('host.bookings.confirm', $this->booking))->assertRedirect(route('login'));
        $this->confirm($this->guest)->assertForbidden();

        $this->assertSame('pending', $this->booking->fresh()->status);
    }

    public function test_step_2_list_offers_pending_filter_with_count(): void
    {
        $this->otherBooking(['status' => 'confirmed', 'booking_code' => 'BK-DONE0001']);

        $this->actingAs($this->receptionist)->get(route('host.bookings.index'))
            ->assertSee('Chờ xác nhận (1)')
            ->assertSee(e(route('host.bookings.index', ['status' => 'pending'])), false);

        $this->get(route('host.bookings.index', ['status' => 'pending']))
            ->assertSee('BK-PENDING1')
            ->assertDontSee('BK-DONE0001');
    }

    public function test_steps_4_5_detail_shows_precheck_passed(): void
    {
        $this->actingAs($this->receptionist)->get(route('host.bookings.show', $this->booking))
            ->assertOk()
            ->assertSee('Kiểm tra trước khi xác nhận')
            ->assertSee('Phòng không bảo trì và không trùng lịch với phiếu khác.')
            ->assertSee('trong <strong>24 giờ</strong>', false)
            ->assertSee('Xác nhận đặt phòng');
    }

    public function test_steps_7_to_11_confirm_sets_awaiting_deposit_with_deadline_and_notifies_guest(): void
    {
        $this->confirm()
            ->assertRedirect(route('host.bookings.show', $this->booking))
            ->assertSessionHas('success', fn ($message) => str_contains($message, 'Chờ đặt cọc')
                && str_contains($message, '300.000 VND')
                && str_contains($message, '09:00 14/12/2026')
                && str_contains($message, 'Đã gửi email'));

        $booking = $this->booking->fresh();
        $this->assertSame('awaiting_deposit', $booking->status);
        $this->assertSame($this->receptionist->id, $booking->confirmed_by_user_id);
        $this->assertTrue($booking->confirmed_at->equalTo(now()));

        $deposit = Payment::sole();
        $this->assertSame('deposit', $deposit->type);
        $this->assertSame(300000.0, (float) $deposit->deposit_amount);
        $this->assertSame('unpaid', $deposit->status);
        $this->assertTrue($deposit->deposit_deadline->equalTo(now()->addHours(24)));

        $this->assertSame(1, $this->guest->notifications()->count());
        Mail::assertSent(BookingConfirmedMail::class, fn (BookingConfirmedMail $mail) => $mail->hasTo('khach@example.com')
            && $mail->deposit->is($deposit));

        $this->get(route('host.bookings.show', $this->booking))
            ->assertSee('Lễ Tân Mai')
            ->assertSee('14/12/2026 09:00');
    }

    public function test_confirmation_email_contains_deposit_amount_and_deadline(): void
    {
        $this->confirm();

        $mail = new BookingConfirmedMail($this->booking->fresh(), Payment::sole());

        $mail->assertSeeInHtml('BK-PENDING1')
            ->assertSeeInHtml('300.000 VND')
            ->assertSeeInHtml('09:00 14/12/2026')
            ->assertSeeInHtml('chưa được giữ chắc chắn')
            ->assertSeeInHtml(route('guest.payments.show', Payment::sole()));
    }

    public function test_a1_qd02_booking_no_longer_pending_cannot_be_confirmed(): void
    {
        $this->booking->update(['status' => 'cancelled']);

        $this->confirm()->assertSessionHas('error', 'Phiếu BK-PENDING1 đã được xử lý trước đó (trạng thái hiện tại: Đã hủy), không thể xác nhận.');

        $this->assertSame('cancelled', $this->booking->fresh()->status);
        $this->assertSame(0, Payment::count());
        Mail::assertNothingSent();
    }

    public function test_a1_confirming_twice_does_not_create_second_deposit(): void
    {
        $this->confirm();
        $this->confirm()->assertSessionHas('error', fn ($message) => str_contains($message, 'đã được xử lý'));

        $this->assertSame(1, Payment::count());
        Mail::assertSentCount(1);
    }

    public function test_a2_check_in_date_in_the_past_is_rejected(): void
    {
        $this->booking->update(['check_in_date' => '2026-12-12', 'check_out_date' => '2026-12-14']);

        $this->confirm()
            ->assertSessionHas('error', 'Không thể xác nhận phiếu BK-PENDING1. Vui lòng kiểm tra:')
            ->assertSessionHasErrors(['confirm' => 'Ngày nhận phòng (12/12/2026) đã qua.']);

        $this->assertSame('pending', $this->booking->fresh()->status);
        $this->assertSame(0, Payment::count());
    }

    public function test_a2_guest_count_over_current_room_capacity_is_rejected(): void
    {
        $this->room->roomType->update(['capacity' => 1]);

        $this->confirm()->assertSessionHasErrors(['confirm' => 'Số khách (2) vượt quá sức chứa của loại phòng Phòng Biển (tối đa 1 khách).']);
        $this->assertSame('pending', $this->booking->fresh()->status);
    }

    public function test_a3_qd03_overlapping_booking_is_rejected(): void
    {
        $this->otherBooking([]);

        $this->confirm()->assertSessionHasErrors([
            'confirm' => 'Loại phòng Phòng Biển đã hết phòng trong khoảng thời gian lưu trú này.',
        ]);

        $this->assertSame('pending', $this->booking->fresh()->status);
        $this->assertNull($this->booking->fresh()->confirmed_at);
        Mail::assertNothingSent();
    }

    public function test_a3_cancelled_or_adjacent_bookings_do_not_block_confirmation(): void
    {
        $this->otherBooking(['status' => 'cancelled']);
        $this->otherBooking(['booking_code' => 'BK-NEXT0001', 'check_in_date' => '2026-12-22', 'check_out_date' => '2026-12-24']);

        $this->confirm()->assertSessionHas('success');
        $this->assertSame('awaiting_deposit', $this->booking->fresh()->status);
    }

    public function test_a4_maintenance_room_is_rejected(): void
    {
        $this->room->update(['status' => 'maintenance']);

        $this->confirm()->assertSessionHasErrors(['confirm' => 'Loại phòng Phòng Biển đã hết phòng trong khoảng thời gian lưu trú này.']);
        $this->assertSame('pending', $this->booking->fresh()->status);
    }

    public function test_detail_page_shows_problems_and_disables_confirm_button(): void
    {
        $this->room->update(['status' => 'maintenance']);

        $this->actingAs($this->receptionist)->get(route('host.bookings.show', $this->booking))
            ->assertSee('Phiếu chưa thể xác nhận:')
            ->assertSee('Loại phòng Phòng Biển đã hết phòng trong khoảng thời gian lưu trú này.')
            ->assertSee('title="Phiếu chưa đạt điều kiện xác nhận"', false)
            ->assertSee('Từ chối yêu cầu');
    }

    public function test_a5_reject_request_records_reason_and_notifies_guest(): void
    {
        $this->actingAs($this->receptionist)
            ->from(route('host.bookings.show', $this->booking))
            ->post(route('host.bookings.cancel', $this->booking), ['reason' => ''])
            ->assertSessionHasErrors(['reason' => 'Vui lòng nhập lý do.']);

        $this->post(route('host.bookings.cancel', $this->booking), ['reason' => 'Phòng đang sửa điều hoà'])
            ->assertSessionHas('success', 'Đã từ chối yêu cầu đặt phòng BK-PENDING1 và lưu lý do.');

        $booking = $this->booking->fresh('cancellation');
        $this->assertSame('cancelled', $booking->status);
        $this->assertSame('Phòng đang sửa điều hoà', $booking->cancellation->reason);
        $this->assertSame($this->receptionist->id, $booking->cancellation->cancelled_by_user_id);
        $this->assertSame('Yêu cầu đặt phòng bị từ chối', $this->guest->notifications()->first()->data['title']);
    }

    public function test_a6_mail_failure_still_keeps_confirmation(): void
    {
        Mail::shouldReceive('to')->andThrow(new \RuntimeException('SMTP không phản hồi'));

        $this->confirm()->assertSessionHas('success', fn ($message) => str_contains($message, 'chưa gửi được email'));

        $this->assertSame('awaiting_deposit', $this->booking->fresh()->status);
        $this->assertSame(1, Payment::count());
        $this->assertSame(1, $this->guest->notifications()->count());
    }

    public function test_a7_database_error_keeps_previous_state(): void
    {
        Payment::creating(fn () => throw new \RuntimeException('Mất kết nối CSDL'));

        $this->confirm()->assertSessionHas('error', 'Xác nhận đặt phòng thất bại do lỗi hệ thống. Phiếu vẫn giữ trạng thái "Chờ xác nhận", vui lòng thử lại.');

        $booking = $this->booking->fresh();
        $this->assertSame('pending', $booking->status);
        $this->assertNull($booking->confirmed_at);
        $this->assertNull($booking->confirmed_by_user_id);
        Mail::assertNothingSent();
    }

    public function test_qd06_deadline_follows_hotel_policy_setting(): void
    {
        config(['hotel.deposit_deadline_hours' => 12]);

        $this->confirm();

        $this->assertTrue(Payment::sole()->deposit_deadline->equalTo(now()->addHours(12)));
    }

    public function test_host_can_also_confirm(): void
    {
        $host = User::factory()->create(['role' => 'host']);

        $this->confirm($host)->assertSessionHas('success');
        $this->assertSame($host->id, $this->booking->fresh()->confirmed_by_user_id);
    }
}

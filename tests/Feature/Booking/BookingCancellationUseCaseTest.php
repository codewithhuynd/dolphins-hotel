<?php

namespace Tests\Feature\Booking;

use App\Models\Booking;
use App\Models\BookingCancellation;
use App\Models\Payment;
use App\Models\PaymentTransaction;
use App\Models\Room;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BookingCancellationUseCaseTest extends TestCase
{
    use RefreshDatabase;

    private User $guest;

    private User $receptionist;

    private Booking $booking;

    private const BANK = [
        'bank_name' => 'Vietcombank',
        'bank_account_number' => '0123456789',
        'bank_account_name' => 'NGUYEN VAN A',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        config(['hotel.free_cancellation_days' => 3]);

        $this->guest = User::factory()->create(['role' => 'guest']);
        $this->receptionist = User::factory()->create(['role' => 'receptionist', 'full_name' => 'Lễ Tân Mai']);

        $this->booking = Booking::factory()->create([
            'booking_code' => 'BK-CANCEL01',
            'user_id' => $this->guest->id,
            'room_id' => Room::factory()->create(),
            'status' => 'confirmed',
        ]);
    }

    private function paidDeposit(?Booking $booking = null): Payment
    {
        return Payment::factory()->create([
            'booking_id' => ($booking ?? $this->booking)->id,
            'amount' => 300000,
            'status' => 'paid',
        ]);
    }

    private function guestCancel(array $data = [], ?Booking $booking = null)
    {
        $booking ??= $this->booking;

        return $this->actingAs($this->guest)
            ->from(route('guest.bookings.cancel-form', $booking))
            ->post(route('guest.bookings.cancel', $booking), array_merge(['reason' => 'Lịch trình của tôi thay đổi'], $data));
    }

    private function staffCancel(array $data = [], ?Booking $booking = null)
    {
        $booking ??= $this->booking;

        return $this->actingAs($this->receptionist)
            ->from(route('host.bookings.show', $booking))
            ->post(route('host.bookings.cancel', $booking), array_merge(['reason' => 'Phòng gặp sự cố điện nước'], $data));
    }

    public function test_main_flow_guest_cancels_unpaid_booking(): void
    {
        $this->booking->update(['status' => 'awaiting_deposit']);
        $deposit = Payment::factory()->create(['booking_id' => $this->booking->id, 'status' => 'unpaid']);

        $this->guestCancel()
            ->assertRedirect(route('guest.bookings.index'))
            ->assertSessionHas('success', fn ($m) => str_contains($m, 'Đã hủy đặt phòng BK-CANCEL01 thành công.'));

        $this->assertSame('cancelled', $this->booking->fresh()->status);
        $this->assertSame('expired', $deposit->fresh()->status);

        $cancellation = $this->booking->fresh()->cancellation;
        $this->assertTrue($cancellation->refund_completed);
        $this->assertSame(0.0, (float) $cancellation->refund_amount);
    }

    public function test_step4_cancel_form_shows_payment_summary(): void
    {
        $this->paidDeposit();

        $this->actingAs($this->guest)->get(route('guest.bookings.cancel-form', $this->booking))
            ->assertOk()
            ->assertSee('Thông tin thanh toán khi hủy')
            ->assertSee('Đã thanh toán / đã chuyển: <strong>300.000 VND</strong>', false)
            ->assertSee('Số tiền được hoàn: <strong>300.000 VND</strong>', false)
            ->assertSee('name="bank_account_number"', false);
    }

    public function test_step4_unpaid_booking_form_hides_bank_fields(): void
    {
        $this->actingAs($this->guest)->get(route('guest.bookings.cancel-form', $this->booking))
            ->assertOk()
            ->assertSee('Bạn chưa thanh toán khoản nào nên không phát sinh hoàn tiền.')
            ->assertDontSee('name="bank_account_number"', false);
    }

    public function test_a1_must_login(): void
    {
        $this->post(route('guest.bookings.cancel', $this->booking), ['reason' => 'Lịch trình thay đổi'])
            ->assertRedirect(route('login'));
        $this->post(route('host.bookings.cancel', $this->booking), ['reason' => 'x'])
            ->assertRedirect(route('login'));

        $this->assertSame('confirmed', $this->booking->fresh()->status);
    }

    public function test_a2_booking_not_found(): void
    {
        $this->actingAs($this->guest)->post('/my-bookings/999999/cancel', ['reason' => 'Lịch trình thay đổi'])
            ->assertNotFound();
    }

    public function test_a3_guest_cannot_cancel_someone_elses_booking(): void
    {
        $other = User::factory()->create(['role' => 'guest']);

        $this->actingAs($other)->post(route('guest.bookings.cancel', $this->booking), ['reason' => 'Lịch trình thay đổi'])
            ->assertForbidden();

        $this->assertSame('confirmed', $this->booking->fresh()->status);
        $this->assertSame(0, BookingCancellation::count());
    }

    public function test_qd01_guest_role_cannot_use_staff_cancel(): void
    {
        $this->actingAs($this->guest)->post(route('host.bookings.cancel', $this->booking), ['reason' => 'Huỷ thử'])
            ->assertForbidden();

        $this->assertSame('confirmed', $this->booking->fresh()->status);
    }

    public function test_a4_already_cancelled(): void
    {
        $this->booking->update(['status' => 'cancelled']);

        $this->guestCancel()
            ->assertRedirect(route('guest.bookings.index'))
            ->assertSessionHas('error', 'Đặt phòng BK-CANCEL01 đã được hủy trước đó.');

        $this->staffCancel()->assertSessionHas('error', 'Đặt phòng BK-CANCEL01 đã được hủy trước đó.');

        $this->assertSame(0, BookingCancellation::count());
    }

    public function test_a5_cannot_cancel_during_stay_or_after_checkout(): void
    {
        $this->booking->update(['status' => 'checked_in']);
        $this->guestCancel()->assertSessionHas('error', 'Không thể hủy: khách đang trong thời gian lưu trú.');
        $this->staffCancel()->assertSessionHas('error', 'Không thể hủy: khách đang trong thời gian lưu trú.');
        $this->assertSame('checked_in', $this->booking->fresh()->status);

        // Trạng thái "Đã check-out" đã gộp vào "Hoàn tất".
        foreach (['completed'] as $status) {
            $this->booking->update(['status' => $status]);
            $this->staffCancel()->assertSessionHas('error', 'Không thể hủy: đặt phòng đã hoàn tất (khách đã trả phòng).');
            $this->assertSame($status, $this->booking->fresh()->status);
        }

        $this->assertSame(0, BookingCancellation::count());
    }

    public function test_a6_reason_is_required(): void
    {
        $this->guestCancel(['reason' => ''])->assertSessionHasErrors(['reason' => 'Vui lòng nhập lý do hủy phòng.']);
        $this->staffCancel(['reason' => ''])->assertSessionHasErrors(['reason' => 'Vui lòng nhập lý do.']);

        $this->assertSame('confirmed', $this->booking->fresh()->status);
    }

    public function test_a6_refund_needs_bank_account(): void
    {
        $this->paidDeposit();

        $this->guestCancel()->assertSessionHasErrors(['bank_name', 'bank_account_number', 'bank_account_name']);

        $this->assertSame('confirmed', $this->booking->fresh()->status);
    }

    public function test_a7_opening_form_without_confirming_changes_nothing(): void
    {
        $this->actingAs($this->guest)->get(route('guest.bookings.cancel-form', $this->booking))->assertOk();
        $this->actingAs($this->receptionist)->get(route('host.bookings.show', $this->booking))->assertOk()
            ->assertSee('Thông tin thanh toán khi hủy');

        $this->assertSame('confirmed', $this->booking->fresh()->status);
        $this->assertSame(0, BookingCancellation::count());
    }

    public function test_a8_system_error_keeps_booking_unchanged(): void
    {
        $deposit = Payment::factory()->create(['booking_id' => $this->booking->id, 'status' => 'unpaid']);
        BookingCancellation::creating(fn () => throw new \RuntimeException('DB down'));

        $this->guestCancel()
            ->assertSessionHas('error', 'Hủy đặt phòng thất bại do lỗi hệ thống. Đặt phòng vẫn giữ nguyên trạng thái, vui lòng thử lại.');
        $this->staffCancel()
            ->assertSessionHas('error', 'Hủy đặt phòng thất bại do lỗi hệ thống. Đặt phòng vẫn giữ nguyên trạng thái, vui lòng thử lại.');

        $this->assertSame('confirmed', $this->booking->fresh()->status);
        $this->assertSame('unpaid', $deposit->fresh()->status);
        $this->assertSame(0, BookingCancellation::count());
    }

    public function test_qd06_stores_reason_time_and_actor(): void
    {
        $this->travelTo(now()->setTime(9, 30));

        $this->staffCancel()->assertSessionHas('success');

        $cancellation = $this->booking->fresh()->cancellation;
        $this->assertSame('Phòng gặp sự cố điện nước', $cancellation->reason);
        $this->assertSame('host', $cancellation->cancelled_by_type);
        $this->assertSame($this->receptionist->id, $cancellation->cancelled_by_user_id);
        $this->assertTrue($cancellation->cancelled_at->equalTo(now()));

        $this->actingAs($this->receptionist)->get(route('host.bookings.show', $this->booking))
            ->assertSee('Lễ Tân Mai')
            ->assertSee('Khách sạn');
    }

    public function test_qd07_guest_cancels_early_gets_full_refund(): void
    {
        $this->paidDeposit();

        $this->guestCancel(self::BANK)
            ->assertSessionHas('success', fn ($m) => str_contains($m, 'Khách sạn sẽ hoàn 300.000 VND'));

        $cancellation = $this->booking->fresh()->cancellation;
        $this->assertSame(300000.0, (float) $cancellation->refund_amount);
        $this->assertSame(0.0, (float) $cancellation->forfeited_amount);
        $this->assertFalse($cancellation->refund_completed);
        $this->assertSame('0123456789', $cancellation->bank_account_number);
    }

    public function test_qd07_guest_cancels_late_loses_deposit(): void
    {
        $this->booking->update(['check_in_date' => now()->addDays(2)->toDateString(), 'check_out_date' => now()->addDays(4)->toDateString()]);
        $this->paidDeposit();

        $this->actingAs($this->guest)->get(route('guest.bookings.cancel-form', $this->booking))
            ->assertSee('Theo chính sách, hủy trong vòng 3 ngày')
            ->assertDontSee('name="bank_account_number"', false);

        $this->guestCancel()
            ->assertSessionHas('success', fn ($m) => str_contains($m, 'khách sạn giữ lại 300.000 VND'));

        $cancellation = $this->booking->fresh()->cancellation;
        $this->assertSame(0.0, (float) $cancellation->refund_amount);
        $this->assertSame(300000.0, (float) $cancellation->forfeited_amount);
        $this->assertTrue($cancellation->refund_completed);
        $this->assertStringContainsString('không hoàn cọc theo chính sách', $cancellation->reason);
    }

    public function test_qd07_late_cancel_refunds_amount_paid_above_deposit(): void
    {
        $this->booking->update(['check_in_date' => now()->addDay()->toDateString(), 'check_out_date' => now()->addDays(3)->toDateString()]);
        $this->paidDeposit();
        PaymentTransaction::create([
            'transaction_code' => PaymentTransaction::generateCode(),
            'booking_id' => $this->booking->id,
            'amount' => 200000,
            'method' => 'cash',
            'status' => 'success',
            'idempotency_key' => 'extra-1',
            'recorded_by_user_id' => $this->receptionist->id,
            'recorded_at' => now(),
        ]);

        $this->guestCancel(self::BANK)->assertSessionHas('success');

        $cancellation = $this->booking->fresh()->cancellation;
        $this->assertSame(300000.0, (float) $cancellation->forfeited_amount);
        $this->assertSame(200000.0, (float) $cancellation->refund_amount);
    }

    /**
     * Thay cho "minh chứng chuyển khoản đang chờ duyệt được tính là đã trả": không còn minh chứng,
     * chỉ tiền thực nhận (giao dịch) mới được hoàn; khoản cọc chưa thanh toán không phát sinh hoàn tiền.
     */
    public function test_qd07_unpaid_deposit_is_not_refunded(): void
    {
        $deposit = Payment::factory()->create(['booking_id' => $this->booking->id, 'status' => 'unpaid']);

        $this->guestCancel()->assertSessionHas('success');

        $cancellation = $this->booking->fresh()->cancellation;
        $this->assertSame(0.0, (float) $cancellation->refund_amount);
        $this->assertTrue((bool) $cancellation->refund_completed);
        $this->assertSame('expired', $deposit->fresh()->status);
    }

    public function test_qd07_hotel_cancel_refunds_everything_even_when_late(): void
    {
        $this->booking->update(['check_in_date' => now()->addDay()->toDateString(), 'check_out_date' => now()->addDays(3)->toDateString()]);
        $this->paidDeposit();

        $this->staffCancel()
            ->assertSessionHas('success', fn ($m) => str_contains($m, 'Khách đã thanh toán 300.000 VND'));

        $cancellation = $this->booking->fresh()->cancellation;
        $this->assertSame(300000.0, (float) $cancellation->refund_amount);
        $this->assertSame(0.0, (float) $cancellation->forfeited_amount);
        $this->assertFalse($cancellation->refund_completed);

        $this->actingAs($this->receptionist)->get(route('host.bookings.show', $this->booking))
            ->assertSee('Số tiền cần hoàn')
            ->assertSee('300.000 VND');
    }

    public function test_qd09_room_is_released_after_cancel(): void
    {
        $room = $this->booking->room;
        $in = $this->booking->check_in_date->toDateString();
        $out = $this->booking->check_out_date->toDateString();

        $this->assertNotNull($room->unavailableReason($in, $out));

        $this->guestCancel();

        $this->assertNull($room->fresh()->unavailableReason($in, $out));
    }

    /** Không còn "từ chối yêu cầu" (trạng thái Chờ xác nhận đã bỏ): lễ tân hủy đơn đang chờ cọc như hủy thường. */
    public function test_staff_cancel_awaiting_deposit_booking(): void
    {
        $this->booking->update(['status' => 'awaiting_deposit']);

        $this->staffCancel()->assertSessionHas('success', 'Đã hủy đặt phòng BK-CANCEL01.');

        $this->assertSame('cancelled', $this->booking->fresh()->status);
    }

    public function test_staff_can_cancel_walk_in_booking_without_account(): void
    {
        $walkIn = Booking::factory()->create([
            'user_id' => null,
            'source' => Booking::SOURCE_WALK_IN,
            'status' => 'awaiting_deposit',
        ]);
        $deposit = Payment::factory()->create(['booking_id' => $walkIn->id, 'status' => 'unpaid']);

        $this->staffCancel([], $walkIn)
            ->assertSessionHas('success', 'Đã hủy đặt phòng '.$walkIn->booking_code.'.');

        $this->assertSame('cancelled', $walkIn->fresh()->status);
        $this->assertSame('expired', $deposit->fresh()->status);
    }
}

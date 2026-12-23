<?php

namespace Tests\Feature\Payment;

use App\Mail\RefundCompletedMail;
use App\Models\Booking;
use App\Models\Payment;
use App\Models\PaymentTransaction;
use App\Models\RefundTransaction;
use App\Models\Room;
use App\Models\User;
use App\Services\BookingCancellationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\InteractsWithVnpay;
use Tests\TestCase;

class RefundProcessingUseCaseTest extends TestCase
{
    use InteractsWithVnpay;
    use RefreshDatabase;

    private User $guest;

    private User $receptionist;

    private User $host;

    private Booking $booking;

    private Payment $deposit;

    private const BANK = [
        'bank_name' => 'Vietcombank',
        'bank_account_number' => '0123456789',
        'bank_account_name' => 'NGUYEN VAN A',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        config(['hotel.free_cancellation_days' => 3, 'hotel.refund_approval_threshold' => 5000000]);

        $this->guest = User::factory()->create(['role' => 'guest']);
        $this->receptionist = User::factory()->create(['role' => 'receptionist', 'full_name' => 'Lễ Tân Mai']);
        $this->host = User::factory()->create(['role' => 'host', 'full_name' => 'Chủ KS']);

        $this->booking = Booking::factory()->create([
            'booking_code' => 'BK-REFUND01',
            'user_id' => $this->guest->id,
            'room_id' => Room::factory()->create(),
            'status' => 'confirmed',
        ]);

        $this->deposit = Payment::factory()->create([
            'booking_id' => $this->booking->id,
            'amount' => 300000,
            'status' => 'paid',
        ]);
    }

    private function cancel(bool $byHotel = false, ?Booking $booking = null, ?array $bank = self::BANK): void
    {
        app(BookingCancellationService::class)->cancel(
            $booking ?? $this->booking,
            byHotel: $byHotel,
            userId: $byHotel ? $this->receptionist->id : $this->guest->id,
            reason: 'Lịch trình thay đổi',
            bank: $byHotel ? null : $bank,
        );
    }

    private function depositTx(): PaymentTransaction
    {
        return $this->deposit->transactions()->firstOrFail();
    }

    private function refund(array $data = [], ?User $user = null, ?Booking $booking = null)
    {
        $booking ??= $this->booking;

        return $this->actingAs($user ?? $this->receptionist)
            ->from(route('host.refunds.show', $booking))
            ->post(route('host.refunds.store', $booking), array_merge([
                'source' => 'tx:'.$this->depositTx()->id,
                'amount' => '300.000',
                'method' => 'cash',
                'refund_done' => '1',
                'idempotency_key' => 'key-'.uniqid(),
            ], $data));
    }

    public function test_main_flow_cash_refund(): void
    {
        $this->cancel();

        $this->actingAs($this->receptionist)->get(route('host.refunds.index'))
            ->assertOk()->assertSee('BK-REFUND01')->assertSee('Chờ hoàn tiền');

        $this->actingAs($this->receptionist)->get(route('host.refunds.show', $this->booking))
            ->assertOk()
            ->assertSee('Lịch trình thay đổi')
            ->assertSee('Được hoàn')
            ->assertSee('300.000 VND')
            ->assertSee($this->depositTx()->transaction_code)
            ->assertSee('Tiền mặt')
            ->assertSee('Chuyển khoản');

        $this->refund()
            ->assertRedirect(route('host.refunds.show', $this->booking))
            ->assertSessionHas('success', fn ($m) => str_contains($m, '300.000 VND (Tiền mặt)') && str_contains($m, 'Đã hoàn tiền đầy đủ'));

        $refund = RefundTransaction::sole();
        $this->assertSame($this->depositTx()->id, $refund->payment_transaction_id);
        $this->assertSame(300000.0, (float) $refund->amount);
        $this->assertSame('cash', $refund->method);
        $this->assertSame($this->receptionist->id, $refund->refunded_by_user_id);
        $this->assertNotNull($refund->refunded_at);
        $this->assertStringStartsWith('HT-', $refund->refund_code);

        $cancellation = $this->booking->cancellation()->first();
        $this->assertTrue($cancellation->refund_completed);
        $this->assertSame('Đã hoàn tiền', $cancellation->refundStatusLabel());
        $this->assertSame('refunded', $this->depositTx()->status);
        $this->assertSame('refunded', $this->deposit->fresh()->status);

        Mail::assertSent(RefundCompletedMail::class, fn ($mail) => $mail->hasTo($this->guest->email));

        $this->actingAs($this->receptionist)->get(route('host.refunds.show', $this->booking))
            ->assertSee($refund->refund_code)
            ->assertSee('Lễ Tân Mai')
            ->assertSee('đã được hoàn tiền đầy đủ');
    }

    public function test_main_flow_bank_transfer_refund(): void
    {
        $this->cancel();

        $this->refund(array_merge(self::BANK, ['method' => 'banking', 'reference_code' => 'ft 2435 0001']))
            ->assertSessionHas('success');

        $refund = RefundTransaction::sole();
        $this->assertSame('banking', $refund->method);
        $this->assertSame('FT24350001', $refund->reference_code);
        $this->assertSame('0123456789', $refund->bank_account_number);
        $this->assertTrue($this->booking->cancellation()->first()->refund_completed);
    }

    public function test_qd01_only_staff_can_process_refunds(): void
    {
        $this->cancel();

        $this->get(route('host.refunds.index'))->assertRedirect(route('login'));
        $this->actingAs($this->guest)->get(route('host.refunds.show', $this->booking))->assertForbidden();
        $this->actingAs($this->guest)->post(route('host.refunds.store', $this->booking), [])->assertForbidden();

        $this->assertSame(0, RefundTransaction::count());
    }

    public function test_a1_booking_not_found(): void
    {
        $this->actingAs($this->receptionist)->get('/host/refunds/999999')->assertNotFound();

        $this->actingAs($this->receptionist)->get(route('host.refunds.index', ['q' => 'BK-KHONGCO1']))
            ->assertOk()->assertSee('Không tìm thấy thông tin đặt phòng có mã &quot;BK-KHONGCO1&quot;.', false);
    }

    public function test_a2_booking_not_cancelled(): void
    {
        $this->actingAs($this->receptionist)->get(route('host.refunds.show', $this->booking))
            ->assertRedirect(route('host.refunds.index', ['state' => 'all']))
            ->assertSessionHas('error', 'Đặt phòng BK-REFUND01 chưa bị hủy nên không thể xử lý hoàn tiền.');

        $this->refund()->assertSessionHasErrors(['refund' => 'Đặt phòng BK-REFUND01 chưa bị hủy nên không thể xử lý hoàn tiền.']);

        $this->assertSame(0, RefundTransaction::count());
        $this->assertSame('success', $this->depositTx()->status);
    }

    public function test_a3_cancelled_booking_without_payment(): void
    {
        $unpaid = Booking::factory()->create(['booking_code' => 'BK-NOPAY001', 'user_id' => $this->guest->id, 'status' => 'awaiting_deposit']);
        $this->cancel(booking: $unpaid);

        $this->actingAs($this->receptionist)->get(route('host.refunds.show', $unpaid))
            ->assertRedirect()
            ->assertSessionHas('error', 'Đặt phòng BK-NOPAY001 chưa phát sinh thanh toán nên không có khoản tiền cần hoàn.');

        $this->actingAs($this->receptionist)->get(route('host.refunds.index', ['state' => 'all']))
            ->assertDontSee('<td style="font-weight:700;">BK-NOPAY001</td>', false);
    }

    public function test_a4_late_cancellation_refund_is_zero(): void
    {
        $this->booking->update(['check_in_date' => now()->addDay()->toDateString(), 'check_out_date' => now()->addDays(3)->toDateString()]);
        $this->cancel();

        $this->actingAs($this->receptionist)->get(route('host.refunds.show', $this->booking))
            ->assertOk()
            ->assertSee('Khách hàng không đủ điều kiện hoàn tiền: số tiền được hoàn là 0 VND')
            ->assertDontSee('Xác nhận đã hoàn tiền');

        $this->refund()->assertSessionHasErrors('refund');

        $this->assertSame(0, RefundTransaction::count());

        $this->actingAs($this->receptionist)->get(route('host.refunds.index', ['state' => 'none']))
            ->assertSee('BK-REFUND01')->assertSee('Không được hoàn');
    }

    public function test_a5_leaving_without_confirming_creates_nothing(): void
    {
        $this->cancel();

        $this->actingAs($this->receptionist)->get(route('host.refunds.show', $this->booking))
            ->assertSee('href="'.route('host.refunds.index').'" class="btn btn-light">Hủy</a>', false);

        $this->assertSame(0, RefundTransaction::count());
        $this->assertFalse($this->booking->cancellation()->first()->refund_completed);
    }

    public function test_a6_invalid_amount(): void
    {
        $this->cancel();

        $this->refund(['amount' => '0'])->assertSessionHasErrors(['amount' => 'Số tiền hoàn phải lớn hơn 0. Vui lòng kiểm tra lại.']);
        $this->refund(['amount' => 'abc'])->assertSessionHasErrors('amount');
        $this->refund(['amount' => '300001'])->assertSessionHasErrors([
            'amount' => 'Số tiền hoàn không hợp lệ: theo chính sách hủy, khách chỉ còn được hoàn tối đa 300.000 VND. Vui lòng kiểm tra lại.',
        ]);

        $this->assertSame(0, RefundTransaction::count());
    }

    public function test_a7_must_confirm_refund_was_actually_done(): void
    {
        $this->cancel();

        $this->refund(['refund_done' => null])
            ->assertSessionHasErrors(['refund_done' => 'Bạn cần trả tiền mặt cho khách trước khi xác nhận hoàn tiền.']);

        $this->assertSame(0, RefundTransaction::count());
        $this->assertFalse($this->booking->cancellation()->first()->refund_completed);
    }

    public function test_a8_bank_transfer_needs_account_info(): void
    {
        $this->cancel(byHotel: true);

        $this->actingAs($this->receptionist)->get(route('host.refunds.show', $this->booking))
            ->assertSee('Khách chưa cung cấp tài khoản nhận tiền');

        $this->refund(['method' => 'banking'])->assertSessionHasErrors([
            'bank_name', 'bank_account_number', 'bank_account_name', 'reference_code',
        ]);

        $this->assertSame(0, RefundTransaction::count());

        $this->refund(array_merge(self::BANK, ['method' => 'banking', 'reference_code' => 'FT1']))->assertSessionHas('success');
        $this->assertSame('0123456789', $this->booking->cancellation()->first()->bank_account_number);
    }

    public function test_a9_save_error_keeps_refund_status(): void
    {
        $this->cancel();
        RefundTransaction::creating(fn () => throw new \RuntimeException('DB down'));

        $this->refund()->assertSessionHasErrors([
            'refund' => 'Lưu giao dịch hoàn tiền thất bại do lỗi hệ thống. Trạng thái hoàn tiền chưa thay đổi, vui lòng thử lại.',
        ]);

        $this->assertFalse($this->booking->cancellation()->first()->refund_completed);
        $this->assertSame('success', $this->depositTx()->status);
        Mail::assertNothingSent();
    }

    public function test_qd05_late_cancel_only_amount_above_deposit_is_refundable(): void
    {
        $this->booking->update(['check_in_date' => now()->addDay()->toDateString(), 'check_out_date' => now()->addDays(3)->toDateString()]);
        $extra = PaymentTransaction::create([
            'transaction_code' => PaymentTransaction::generateCode(),
            'booking_id' => $this->booking->id,
            'amount' => 200000,
            'method' => 'cash',
            'status' => 'success',
            'recorded_at' => now(),
        ]);
        $this->cancel();

        $this->actingAs($this->receptionist)->get(route('host.refunds.show', $this->booking))
            ->assertSee('Khách đã thanh toán')->assertSee('500.000 VND')
            ->assertSee('Giữ lại theo chính sách');

        $this->refund(['source' => 'tx:'.$extra->id, 'amount' => '300000'])->assertSessionHasErrors('amount');
        $this->refund(['source' => 'tx:'.$extra->id, 'amount' => '200000'])->assertSessionHas('success');

        $this->assertTrue($this->booking->cancellation()->first()->refund_completed);
        $this->assertSame('success', $this->depositTx()->status);
        $this->assertSame('refunded', $extra->fresh()->status);
    }

    public function test_qd06_hotel_cancel_refunds_everything(): void
    {
        $this->booking->update(['check_in_date' => now()->addDay()->toDateString(), 'check_out_date' => now()->addDays(3)->toDateString()]);
        $this->cancel(byHotel: true);

        $this->actingAs($this->receptionist)->get(route('host.refunds.show', $this->booking))
            ->assertSee('Khách sạn chủ động hủy nên khách được hoàn toàn bộ');

        $this->refund()->assertSessionHas('success');
        $this->assertTrue($this->booking->cancellation()->first()->refund_completed);
    }

    public function test_qd11_partial_refunds_then_no_duplicate(): void
    {
        $this->cancel();

        $this->refund(['amount' => '100000'])->assertSessionHas('success', fn ($m) => str_contains($m, 'Khách còn được hoàn 200.000 VND.'));
        $this->assertSame('Đã hoàn một phần', $this->booking->cancellation()->first()->refundStatusLabel());
        $this->assertSame('success', $this->depositTx()->status);

        $this->refund(['amount' => '200000'])->assertSessionHas('success');
        $this->assertTrue($this->booking->cancellation()->first()->refund_completed);

        $this->refund(['amount' => '1'])->assertSessionHasErrors(['refund' => 'Đặt phòng BK-REFUND01 đã được hoàn tiền đầy đủ.']);
        $this->assertSame(300000.0, (float) RefundTransaction::sum('amount'));
    }

    public function test_qd11_double_submit_records_once(): void
    {
        $this->cancel();

        $this->refund(['idempotency_key' => 'same-key']);
        $this->refund(['idempotency_key' => 'same-key'])
            ->assertSessionHas('success', fn ($m) => str_contains($m, 'đã được ghi nhận trước đó'));

        $this->assertSame(1, RefundTransaction::count());
    }

    public function test_qd11_same_bank_reference_cannot_be_recorded_twice(): void
    {
        $this->cancel();
        $bank = array_merge(self::BANK, ['method' => 'banking', 'reference_code' => 'FT999']);

        $this->refund(array_merge($bank, ['amount' => '100000']))->assertSessionHas('success');
        $this->refund(array_merge($bank, ['amount' => '100000']))->assertSessionHasErrors('reference_code');

        $this->assertSame(1, RefundTransaction::count());
    }

    public function test_qd09_source_must_be_a_payment_of_this_booking(): void
    {
        $this->cancel();
        $otherTx = PaymentTransaction::create([
            'transaction_code' => PaymentTransaction::generateCode(),
            'booking_id' => Booking::factory()->create()->id,
            'amount' => 300000,
            'method' => 'cash',
            'status' => 'success',
            'recorded_at' => now(),
        ]);

        $this->refund(['source' => 'tx:'.$otherTx->id])->assertSessionHasErrors('source');
        $this->assertSame(0, RefundTransaction::count());
    }

    /**
     * Thay cho test "minh chứng chuyển khoản chưa duyệt được ghi nhận rồi hoàn": luồng mới không còn minh chứng,
     * tiền cọc online là giao dịch VNPay và là nguồn hoàn tiền.
     */
    public function test_qd09_vnpay_deposit_is_the_refund_source(): void
    {
        $booking = $this->awaitingDepositBooking(['user_id' => $this->guest->id, 'check_in_date' => today()->addDays(10)->toDateString(), 'check_out_date' => today()->addDays(12)->toDateString()]);
        $this->get(route('vnpay.ipn', $this->vnpayResult($booking->depositPayment)))->assertJson(['RspCode' => '00']);
        $vnpay = PaymentTransaction::where('booking_id', $booking->id)->sole();
        $this->cancel(byHotel: true, booking: $booking);

        $this->actingAs($this->receptionist)->get(route('host.refunds.show', $booking))
            ->assertSee($vnpay->transaction_code.' · VNPay');

        $this->refund(['source' => 'tx:'.$vnpay->id, 'method' => 'banking', 'reference_code' => 'FT-HOAN-01'] + self::BANK, booking: $booking)->assertSessionHas('success');

        $refund = RefundTransaction::sole();
        $this->assertSame($vnpay->id, $refund->payment_transaction_id);
        $this->assertSame('refunded', $vnpay->fresh()->status);
        $this->assertSame('refunded', $booking->depositPayment->fresh()->status);
        $this->assertTrue($booking->cancellation()->first()->refund_completed);
    }

    public function test_qd12_receptionist_needs_owner_approval_above_threshold(): void
    {
        config(['hotel.refund_approval_threshold' => 200000]);
        $this->cancel();

        $this->actingAs($this->receptionist)->get(route('host.refunds.show', $this->booking))
            ->assertSee('Chuyển chủ khách sạn xác nhận')
            ->assertDontSee('Xác nhận đã hoàn tiền');

        $this->refund()->assertSessionHasErrors(['refund' => 'Khoản hoàn 300.000 VND vượt hạn mức lễ tân được xử lý (200.000 VND). Vui lòng chuyển chủ khách sạn xác nhận trước khi hoàn tiền.']);
        $this->assertSame(0, RefundTransaction::count());

        $this->actingAs($this->receptionist)->post(route('host.refunds.request-approval', $this->booking))->assertSessionHas('success');
        $this->assertSame('Cần duyệt hoàn tiền', $this->host->notifications()->first()?->data['title']);

        $this->actingAs($this->receptionist)->post(route('host.refunds.approve', $this->booking))->assertForbidden();

        $this->actingAs($this->host)->get(route('host.refunds.show', $this->booking))->assertSee('Duyệt cho lễ tân hoàn tiền');
        $this->actingAs($this->host)->post(route('host.refunds.approve', $this->booking))->assertSessionHas('success');
        $this->assertSame($this->host->id, $this->booking->cancellation()->first()->refund_approved_by);

        $this->refund()->assertSessionHas('success');
        $this->assertTrue($this->booking->cancellation()->first()->refund_completed);
    }

    public function test_qd12_owner_can_refund_above_threshold_directly(): void
    {
        config(['hotel.refund_approval_threshold' => 200000]);
        $this->cancel();

        $this->refund(user: $this->host)->assertSessionHas('success');

        $this->assertSame($this->host->id, RefundTransaction::sole()->refunded_by_user_id);
    }

    public function test_walk_in_guest_without_account_gets_mail_at_contact_email(): void
    {
        $walkIn = Booking::factory()->create(['user_id' => null, 'source' => Booking::SOURCE_WALK_IN, 'status' => 'confirmed', 'contact_email' => 'khach@example.com']);
        $deposit = Payment::factory()->create(['booking_id' => $walkIn->id, 'status' => 'paid']);
        $this->cancel(byHotel: true, booking: $walkIn);

        $this->refund(['source' => 'tx:'.$deposit->transactions()->value('id')], booking: $walkIn)->assertSessionHas('success');

        Mail::assertSent(RefundCompletedMail::class, fn ($mail) => $mail->hasTo('khach@example.com'));
    }

    public function test_booking_detail_links_to_refund_page(): void
    {
        $this->cancel();

        $this->actingAs($this->receptionist)->get(route('host.bookings.show', $this->booking))
            ->assertSee('Xử lý hoàn tiền')
            ->assertSee(route('host.refunds.show', $this->booking));
    }
}

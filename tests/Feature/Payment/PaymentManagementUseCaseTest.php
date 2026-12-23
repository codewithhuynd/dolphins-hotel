<?php

namespace Tests\Feature\Payment;

use App\Models\Booking;
use App\Models\Payment;
use App\Models\PaymentTransaction;
use App\Models\Room;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithVnpay;
use Tests\TestCase;

class PaymentManagementUseCaseTest extends TestCase
{
    use InteractsWithVnpay;
    use RefreshDatabase;

    private User $guest;

    private User $receptionist;

    private Booking $booking;

    private Payment $deposit;

    protected function setUp(): void
    {
        parent::setUp();

        $this->guest = User::factory()->create(['role' => 'guest']);
        $this->receptionist = User::factory()->create(['role' => 'receptionist', 'full_name' => 'Lễ Tân Mai']);

        $this->booking = Booking::factory()->create([
            'booking_code' => 'BK-PAYTEST1',
            'user_id' => $this->guest->id,
            'room_id' => Room::factory()->create(['room_name' => 'Phòng Biển']),
            'contact_name' => 'Phạm Văn D',
            'total_price' => 1000000,
            'deposit_amount' => 300000,
            'status' => 'awaiting_deposit',
        ]);

        $this->deposit = Payment::factory()->create([
            'booking_id' => $this->booking->id,
            'amount' => 300000,
            'status' => 'unpaid',
        ]);
    }

    private function pay(string $action, array $data = [], ?Booking $booking = null)
    {
        $booking ??= $this->booking;

        return $this->actingAs($this->receptionist)
            ->from(route('host.payments.record', $booking))
            ->post(route('host.payments.record.store', $booking), array_merge([
                'method' => 'cash',
                'amount' => '300000',
                'idempotency_key' => 'key-'.uniqid(),
                'received_confirmed' => '1',
                'action' => $action,
            ], $data));
    }

    public function test_only_staff_can_manage_payments(): void
    {
        $this->get(route('host.payments.bookings'))->assertRedirect(route('login'));

        $this->actingAs($this->guest)->get(route('host.payments.bookings'))->assertForbidden();
        $this->actingAs($this->guest)->get(route('host.payments.record', $this->booking))->assertForbidden();
        $this->actingAs($this->guest)->post(route('host.payments.record.store', $this->booking), ['action' => 'confirm'])->assertForbidden();

        $this->assertSame(0, PaymentTransaction::count());
    }

    public function test_steps_1_to_3_list_shows_bookings_with_payment_status(): void
    {
        // Trước đây đơn "Chờ xác nhận" bị ẩn khỏi danh sách thu tiền. Trạng thái này đã bỏ:
        // đơn online đang giữ chỗ chờ cọc cũng hiện để khách có thể nộp cọc tại quầy.
        Booking::factory()->create(['booking_code' => 'BK-HOLD0009', 'status' => 'awaiting_deposit']);

        $this->actingAs($this->receptionist)->get(route('host.payments.bookings'))
            ->assertOk()
            ->assertSee('BK-PAYTEST1')
            ->assertSee($this->guest->full_name)
            ->assertSee('1.000.000')
            ->assertSee('Chưa thanh toán')
            ->assertSee('Thu tiền')
            ->assertSee('BK-HOLD0009');
    }

    public function test_step_3_search_by_exact_code_opens_payment_page(): void
    {
        $this->actingAs($this->receptionist)
            ->get(route('host.payments.bookings', ['q' => 'bk-paytest1']))
            ->assertRedirect(route('host.payments.record', $this->booking));
    }

    public function test_filter_owing_and_paid(): void
    {
        $paidBooking = Booking::factory()->create(['booking_code' => 'BK-PAIDFULL', 'status' => 'completed', 'total_price' => 500000]);
        Payment::factory()->create(['booking_id' => $paidBooking->id, 'amount' => 500000, 'status' => 'paid']);

        $this->actingAs($this->receptionist)->get(route('host.payments.bookings', ['state' => 'owing']))
            ->assertSee('BK-PAYTEST1')->assertDontSee('BK-PAIDFULL');

        $this->get(route('host.payments.bookings', ['state' => 'paid']))
            ->assertSee('BK-PAIDFULL')->assertDontSee('BK-PAYTEST1');
    }

    public function test_a1_booking_not_found(): void
    {
        $this->actingAs($this->receptionist)->get(route('host.payments.bookings', ['q' => 'BK-KHONGCO1']))
            ->assertOk()
            ->assertSee('Không tìm thấy thông tin đặt phòng có mã &quot;BK-KHONGCO1&quot;.', false);

        $this->get('/host/payments/bookings/999999')
            ->assertNotFound()
            ->assertSee('Không tìm thấy thông tin');
    }

    public function test_step_4_payment_page_shows_totals(): void
    {
        $this->actingAs($this->receptionist)->get(route('host.payments.record', $this->booking))
            ->assertOk()
            ->assertSee('BK-PAYTEST1')
            ->assertSee($this->guest->full_name)
            ->assertSee('1.000.000 VND')
            ->assertSee('300.000 VND')
            ->assertSee('Ghi nhận thanh toán')
            ->assertSee('Thu tiền cọc');
    }

    public function test_step_7_review_checks_and_records_nothing(): void
    {
        $this->pay('review', ['amount' => '100.000'])
            ->assertOk()
            ->assertViewIs('host.payments.record-review')
            ->assertSee('100.000 VND')
            ->assertSee('900.000 VND')
            ->assertSee('thanh toán <strong>một phần</strong>', false)
            ->assertSee('Tôi đã nhận đủ 100.000 VND tiền mặt từ khách.');

        $this->assertSame(0, PaymentTransaction::count());
    }

    public function test_steps_8_to_11_cash_deposit_is_recorded_and_booking_confirmed(): void
    {
        $response = $this->pay('confirm');

        $transaction = PaymentTransaction::sole();
        $response->assertRedirect(route('host.payments.record', $this->booking))
            ->assertSessionHas('success', fn ($message) => str_contains($message, $transaction->transaction_code)
                && str_contains($message, '300.000 VND (Tiền mặt)')
                && str_contains($message, 'Khách còn phải trả 700.000 VND'))
            ->assertSessionHas('highlight', $transaction->id);

        $this->assertMatchesRegularExpression('/^TT-[A-Z0-9]{8}$/', $transaction->transaction_code);
        $this->assertSame(300000.0, (float) $transaction->amount);
        $this->assertSame('cash', $transaction->method);
        $this->assertSame('success', $transaction->status);
        $this->assertSame($this->receptionist->id, $transaction->recorded_by_user_id);
        $this->assertNotNull($transaction->recorded_at);
        $this->assertSame($this->deposit->id, $transaction->payment_id);

        $this->assertSame('paid', $this->deposit->fresh()->status);
        $this->assertSame('confirmed', $this->booking->fresh()->status);
        $this->assertSame(700000.0, $this->booking->fresh()->remainingToPay());
        $this->assertSame(1, PaymentTransaction::count());

        $this->get(route('host.payments.record', $this->booking))
            ->assertSee($transaction->transaction_code)
            ->assertSee('Lễ Tân Mai')
            ->assertSee('Đã đặt cọc, còn nợ');
        $this->assertSame(1, $this->guest->notifications()->count());
    }

    public function test_a7_partial_payments_accumulate(): void
    {
        $this->pay('confirm', ['amount' => '100000']);

        $booking = $this->booking->fresh();
        $this->assertSame('awaiting_deposit', $booking->status);
        $this->assertSame(100000.0, $booking->paidAmount());
        $this->assertSame(900000.0, $booking->remainingToPay());
        $this->assertSame('Đã cọc một phần', $booking->paymentStatusLabel());
        $this->assertSame('unpaid', $this->deposit->fresh()->status);

        $this->pay('confirm', ['amount' => '200000']);

        $this->assertSame('confirmed', $this->booking->fresh()->status);
        $this->assertSame(300000.0, $this->booking->fresh()->paidAmount());
    }

    public function test_banking_requires_reference_and_records_it(): void
    {
        $this->pay('review', ['method' => 'banking', 'reference_code' => ''])
            ->assertSessionHasErrors(['reference_code' => 'Vui lòng nhập mã giao dịch ngân hàng để đối soát khoản chuyển khoản.']);

        $this->pay('confirm', ['method' => 'banking', 'reference_code' => 'ft 2435 0123']);

        $transaction = PaymentTransaction::sole();
        $this->assertSame('banking', $transaction->method);
        $this->assertSame('FT24350123', $transaction->reference_code);
    }

    public function test_qd07_same_bank_reference_cannot_be_recorded_twice(): void
    {
        $this->pay('confirm', ['method' => 'banking', 'reference_code' => 'FT111', 'amount' => '100000']);

        $this->pay('confirm', ['method' => 'banking', 'reference_code' => 'ft111', 'amount' => '100000'])
            ->assertSessionHasErrors(['reference_code' => 'Mã giao dịch ngân hàng này đã được ghi nhận trước đó, không thể ghi trùng.']);

        $this->assertSame(1, PaymentTransaction::count());
    }

    public function test_qd07_double_submit_records_only_once(): void
    {
        $this->pay('confirm', ['idempotency_key' => 'form-1']);
        $this->pay('confirm', ['idempotency_key' => 'form-1'])
            ->assertSessionHas('success', fn ($message) => str_contains($message, 'đã được ghi nhận trước đó'));

        $this->assertSame(1, PaymentTransaction::count());
        $this->assertSame(300000.0, $this->booking->fresh()->paidAmount());
    }

    public function test_a3_qd05_invalid_amounts_are_rejected(): void
    {
        $this->pay('review', ['amount' => '0'])->assertSessionHasErrors(['amount' => 'Số tiền thanh toán phải lớn hơn 0. Vui lòng nhập lại.']);
        $this->pay('review', ['amount' => '-5000'])->assertSessionHasErrors('amount');
        $this->pay('review', ['amount' => 'abc'])->assertSessionHasErrors('amount');
        $this->pay('confirm', ['amount' => '1000001'])
            ->assertSessionHasErrors(['amount' => 'Số tiền thanh toán không được vượt quá số tiền còn lại (1.000.000 VND). Vui lòng nhập lại.']);

        $this->assertSame(0, PaymentTransaction::count());
    }

    public function test_amount_with_thousand_separators_is_accepted(): void
    {
        $this->pay('confirm', ['amount' => '1.000.000']);

        $this->assertSame(1000000.0, (float) PaymentTransaction::sole()->amount);
    }

    public function test_a4_qd03_qd04_not_recorded_without_staff_confirmation(): void
    {
        $this->pay('confirm', ['received_confirmed' => null])
            ->assertSessionHasErrors(['received_confirmed' => 'Bạn cần xác nhận đã nhận đủ tiền mặt từ khách trước khi ghi nhận.']);

        $this->pay('confirm', ['method' => 'banking', 'reference_code' => 'FT999', 'received_confirmed' => null])
            ->assertSessionHasErrors(['received_confirmed' => 'Bạn cần xác nhận đã kiểm tra tiền đã vào tài khoản trước khi ghi nhận.']);

        $this->assertSame(0, PaymentTransaction::count());
        $this->assertSame('awaiting_deposit', $this->booking->fresh()->status);
    }

    public function test_a5_edit_or_cancel_records_nothing(): void
    {
        $this->pay('edit', ['amount' => '123000'])
            ->assertRedirect(route('host.payments.record', $this->booking))
            ->assertSessionHasInput('amount', '123000');

        $this->pay('review')->assertSee(route('host.payments.record', $this->booking));

        $this->assertSame(0, PaymentTransaction::count());
    }

    public function test_a2_fully_paid_booking_has_nothing_to_pay(): void
    {
        $this->pay('confirm', ['amount' => '1000000']);

        $this->get(route('host.payments.record', $this->booking))
            ->assertSee('Đặt phòng đã được thanh toán đủ, không còn khoản tiền cần thanh toán.')
            ->assertDontSee('Tiếp tục: kiểm tra giao dịch');

        $this->pay('confirm', ['amount' => '1000'])
            ->assertSessionHasErrors(['booking' => 'Đặt phòng đã được thanh toán đủ, không còn khoản tiền cần thanh toán.']);

        $this->assertSame(1, PaymentTransaction::count());
    }

    /** Không còn trạng thái "Chờ xác nhận"; chỉ còn chặn thu tiền cho đơn đã hủy. */
    public function test_cancelled_booking_cannot_receive_payment(): void
    {
        $this->booking->update(['status' => 'cancelled']);

        $this->pay('confirm')->assertSessionHasErrors(['booking' => 'Phiếu đặt phòng đã bị huỷ, không thể ghi nhận thanh toán.']);

        $this->assertSame(0, PaymentTransaction::count());
    }

    public function test_a6_save_error_keeps_previous_data(): void
    {
        PaymentTransaction::creating(fn () => throw new \RuntimeException('Mất kết nối CSDL'));

        $this->pay('confirm')
            ->assertSessionHasErrors(['booking' => 'Không thể ghi nhận thanh toán do lỗi hệ thống. Dữ liệu chưa thay đổi, vui lòng thử lại.'])
            ->assertSessionHasInput('amount', '300000');

        PaymentTransaction::flushEventListeners();

        $this->assertSame(0, PaymentTransaction::count());
        $this->assertSame('awaiting_deposit', $this->booking->fresh()->status);
        $this->assertSame('unpaid', $this->deposit->fresh()->status);
    }

    public function test_remaining_amount_is_collected_during_stay_before_checkout(): void
    {
        $this->pay('confirm');
        $this->booking->update(['status' => 'checked_in']);
        $this->booking->room->update(['status' => 'occupied']);

        $this->pay('confirm', ['amount' => '700000']);
        $this->assertSame('checked_in', $this->booking->fresh()->status);
        $this->assertSame('Đã thanh toán đủ', $this->booking->fresh()->paymentStatusLabel());

        $this->actingAs($this->receptionist)->post(route('host.bookings.check-out', $this->booking));

        $this->assertSame('completed', $this->booking->fresh()->status);
        $this->assertSame(0, Payment::where('type', 'final')->count());
    }

    public function test_checkout_of_fully_prepaid_booking_completes_immediately(): void
    {
        $this->pay('confirm', ['amount' => '1000000']);
        $this->booking->update(['status' => 'checked_in']);

        $this->actingAs($this->receptionist)->post(route('host.bookings.check-out', $this->booking));

        $this->assertSame('completed', $this->booking->fresh()->status);
        $this->assertSame(0, Payment::where('type', 'final')->count());
    }

    public function test_qd09_walk_in_customer_without_account_can_pay_by_booking_code(): void
    {
        $walkIn = Booking::factory()->create([
            'booking_code' => 'BK-WALKIN99',
            'user_id' => null,
            'source' => Booking::SOURCE_WALK_IN,
            'status' => 'confirmed',
            'total_price' => 800000,
        ]);

        $this->actingAs($this->receptionist)
            ->get(route('host.payments.bookings', ['q' => 'BK-WALKIN99']))
            ->assertRedirect(route('host.payments.record', $walkIn));

        $this->get(route('host.payments.record', $walkIn))->assertSee('Không có tài khoản (thanh toán theo mã đặt phòng)');

        $this->pay('confirm', ['amount' => '800000'], $walkIn)->assertSessionHas('success');
        $this->assertSame(0.0, $walkIn->fresh()->remainingToPay());
    }

    /**
     * Thay cho luồng duyệt minh chứng: cọc VNPay và tiền thu tại quầy cùng nằm trong một sổ giao dịch,
     * tổng đã trả/còn lại tính trên cả hai.
     */
    public function test_vnpay_deposit_and_counter_payment_share_one_ledger(): void
    {
        $this->deposit->update(['gateway_txn_ref' => 'BK-PAYTEST1-1']);

        $data = $this->vnpayResult($this->deposit);
        $this->get(route('vnpay.ipn', $data))->assertJson(['RspCode' => '00']);
        $this->get(route('vnpay.ipn', $data))->assertJson(['RspCode' => '02']);

        $vnpay = PaymentTransaction::sole();
        $this->assertSame(300000.0, (float) $vnpay->amount);
        $this->assertSame('vnpay', $vnpay->method);
        $this->assertNull($vnpay->recorded_by_user_id);
        $this->assertSame(700000.0, $this->booking->fresh()->remainingToPay());

        $this->actingAs($this->receptionist)->get(route('host.payments.record', $this->booking))->assertSee('VNPay');
        $this->pay('confirm', ['amount' => '700000'])->assertSessionHas('success');

        $this->assertSame(2, PaymentTransaction::count());
        $this->assertSame(0.0, $this->booking->fresh()->remainingToPay());
    }
}

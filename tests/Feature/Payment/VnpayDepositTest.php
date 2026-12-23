<?php

namespace Tests\Feature\Payment;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\BookingCancellation;
use App\Models\HotelSetting;
use App\Models\Payment;
use App\Models\PaymentTransaction;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\User;
use App\Services\VnpayService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\InteractsWithVnpay;
use Tests\TestCase;

/**
 * Đặt phòng online = thanh toán cọc qua VNPay, thanh toán thành công thì đơn tự xác nhận.
 */
class VnpayDepositTest extends TestCase
{
    use InteractsWithVnpay;
    use RefreshDatabase;

    private User $guest;

    private RoomType $type;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        HotelSetting::create(['deposit_percent' => 30]);
        Cache::forget('hotel-setting:deposit_percent');

        $this->guest = User::factory()->create(['role' => 'guest']);
        $this->type = RoomType::factory()->create(['name' => 'Standard', 'price' => 500000, 'capacity' => 2]);
        Room::factory()->ofType($this->type)->create(['room_code' => 'A101']);
    }

    private function bookingData(array $overrides = []): array
    {
        return array_merge([
            'check_in_date' => today()->addDays(3)->toDateString(),
            'check_out_date' => today()->addDays(5)->toDateString(),
            'guest_count' => 2,
            'contact_name' => 'Nguyễn Văn A',
            'contact_phone' => '0901234567',
            'contact_email' => 'khach@example.com',
            'action' => 'confirm',
        ], $overrides);
    }

    private function book(?User $guest = null, array $overrides = [])
    {
        return $this->actingAs($guest ?? $this->guest)
            ->post(route('guest.bookings.store', $this->type), $this->bookingData($overrides));
    }

    private function queryOf(string $url): array
    {
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

        return $query;
    }

    public function test_booking_holds_room_type_and_redirects_to_vnpay_with_signed_deposit_amount(): void
    {
        $response = $this->book();

        $booking = Booking::sole();
        $payment = $booking->depositPayment;

        $this->assertSame(BookingStatus::AwaitingDeposit->value, $booking->status);
        $this->assertNull($booking->room_id);
        $this->assertSame($this->type->id, $booking->room_type_id);
        $this->assertSame('unpaid', $payment->status);
        $this->assertSame(300000.0, $payment->amount);
        $this->assertSame($booking->booking_code.'-1', $payment->gateway_txn_ref);
        $this->assertEqualsWithDelta(15 * 60, now()->diffInSeconds($payment->deposit_deadline), 5);

        $url = $response->headers->get('Location');
        $this->assertStringStartsWith(config('vnpay.url').'?', $url);

        $query = $this->queryOf($url);
        $this->assertSame('30000000', $query['vnp_Amount']);
        $this->assertSame('2.1.0', $query['vnp_Version']);
        $this->assertSame('pay', $query['vnp_Command']);
        $this->assertSame('VND', $query['vnp_CurrCode']);
        $this->assertSame($payment->gateway_txn_ref, $query['vnp_TxnRef']);
        $this->assertSame('Thanh toan coc don '.$booking->booking_code, $query['vnp_OrderInfo']);
        $this->assertSame(route('vnpay.return'), $query['vnp_ReturnUrl']);
        $this->assertSame($payment->deposit_deadline->setTimezone('Asia/Ho_Chi_Minh')->format('YmdHis'), $query['vnp_ExpireDate']);
        $this->assertTrue(app(VnpayService::class)->verify($query), 'Chữ ký vnp_SecureHash phải hợp lệ.');
    }

    public function test_successful_payment_confirms_booking_and_records_one_vnpay_transaction(): void
    {
        $booking = $this->awaitingDepositBooking(['user_id' => $this->guest->id]);
        $staff = User::factory()->create(['role' => 'receptionist']);

        $this->actingAs($this->guest)
            ->get(route('vnpay.return', $this->vnpayResult($booking->depositPayment)))
            ->assertOk()
            ->assertSee('Thanh toán thành công')
            ->assertSee('Đã thanh toán qua VNPay lúc');

        $booking->refresh();
        $this->assertSame('confirmed', $booking->status);
        $this->assertNotNull($booking->confirmed_at);
        $this->assertNull($booking->confirmed_by_user_id);
        $this->assertSame('paid', $booking->depositPayment->status);

        $transaction = PaymentTransaction::sole();
        $this->assertSame(PaymentTransaction::METHOD_VNPAY, $transaction->method);
        $this->assertSame((string) (14000000 + $booking->depositPayment->id), $transaction->reference_code);
        $this->assertNull($transaction->recorded_by_user_id);
        $this->assertSame('00', $transaction->gateway_response['vnp_ResponseCode']);
        $this->assertSame(300000.0, $booking->paidAmount());

        $this->assertDatabaseHas('notifications', ['notifiable_id' => $staff->id]);
        $this->assertStringContainsString('cần xếp phòng', $staff->notifications()->first()->data['message']);
    }

    public function test_invalid_signature_changes_nothing(): void
    {
        $booking = $this->awaitingDepositBooking();
        $data = $this->vnpayResult($booking->depositPayment);
        $data['vnp_Amount'] = '100';

        $this->get(route('vnpay.return', $data))->assertOk()->assertSee('Không xác thực được kết quả');

        $this->assertSame('awaiting_deposit', $booking->fresh()->status);
        $this->assertSame(0, PaymentTransaction::count());
    }

    public function test_wrong_amount_with_valid_signature_changes_nothing(): void
    {
        $booking = $this->awaitingDepositBooking();

        $this->get(route('vnpay.return', $this->vnpayResult($booking->depositPayment, ['vnp_Amount' => '1000000'])))
            ->assertOk()
            ->assertSee('Số tiền không khớp');

        $this->assertSame('awaiting_deposit', $booking->fresh()->status);
        $this->assertSame(0, PaymentTransaction::count());
    }

    public function test_return_url_called_twice_records_only_one_transaction(): void
    {
        $booking = $this->awaitingDepositBooking(['user_id' => $this->guest->id]);
        $data = $this->vnpayResult($booking->depositPayment);

        $this->actingAs($this->guest)->get(route('vnpay.return', $data))->assertOk();
        $this->actingAs($this->guest)->get(route('vnpay.return', $data))->assertOk()->assertSee('Thanh toán thành công');
        $this->get(route('vnpay.ipn', $data))->assertExactJson(['RspCode' => '02', 'Message' => 'Order already confirmed']);

        $this->assertSame(1, PaymentTransaction::count());
        $this->assertSame('confirmed', $booking->fresh()->status);
    }

    public function test_failed_payment_keeps_booking_awaiting_deposit_with_retry_button(): void
    {
        $booking = $this->awaitingDepositBooking(['user_id' => $this->guest->id]);

        $this->actingAs($this->guest)
            ->get(route('vnpay.return', $this->vnpayResult($booking->depositPayment, ['vnp_ResponseCode' => '24', 'vnp_TransactionStatus' => '02'])))
            ->assertOk()
            ->assertSee('Thanh toán chưa thành công')
            ->assertSee('Thanh toán lại')
            ->assertSee(route('guest.bookings.pay', $booking), false);

        $this->assertSame('awaiting_deposit', $booking->fresh()->status);
        $this->assertSame('unpaid', $booking->depositPayment->fresh()->status);
        $this->assertSame(0, PaymentTransaction::count());
    }

    public function test_retry_creates_new_txn_ref_while_hold_is_valid(): void
    {
        $booking = $this->awaitingDepositBooking(['user_id' => $this->guest->id]);

        $response = $this->actingAs($this->guest)->post(route('guest.bookings.pay', $booking));

        $this->assertSame($booking->booking_code.'-2', $booking->depositPayment->fresh()->gateway_txn_ref);
        $this->assertSame($booking->booking_code.'-2', $this->queryOf($response->headers->get('Location'))['vnp_TxnRef']);

        $this->actingAs($this->guest)
            ->get(route('guest.bookings.show', $booking))
            ->assertSee('Chưa thanh toán')
            ->assertSee('data-deposit-countdown', false)
            ->assertSee('Thanh toán lại qua VNPay');
    }

    public function test_retry_is_refused_after_hold_expired(): void
    {
        $booking = $this->awaitingDepositBooking(['user_id' => $this->guest->id], ['deposit_deadline' => now()->subMinute()]);

        $this->actingAs($this->guest)
            ->post(route('guest.bookings.pay', $booking))
            ->assertRedirect(route('guest.bookings.show', $booking))
            ->assertSessionHas('error');
    }

    public function test_ipn_returns_vnpay_response_codes(): void
    {
        $booking = $this->awaitingDepositBooking();
        $payment = $booking->depositPayment;

        $bad = $this->vnpayResult($payment);
        $bad['vnp_SecureHash'] = str_repeat('0', 128);
        $this->get(route('vnpay.ipn', $bad))->assertExactJson(['RspCode' => '97', 'Message' => 'Invalid signature']);

        $this->get(route('vnpay.ipn', $this->vnpayResult($payment, ['vnp_TxnRef' => 'BK-KHONGCO-1'])))
            ->assertExactJson(['RspCode' => '01', 'Message' => 'Order not found']);

        $this->get(route('vnpay.ipn', $this->vnpayResult($payment, ['vnp_Amount' => '1'])))
            ->assertExactJson(['RspCode' => '04', 'Message' => 'Invalid amount']);

        $this->get(route('vnpay.ipn', $this->vnpayResult($payment)))
            ->assertExactJson(['RspCode' => '00', 'Message' => 'Confirm Success']);

        $this->get(route('vnpay.ipn', $this->vnpayResult($payment)))
            ->assertExactJson(['RspCode' => '02', 'Message' => 'Order already confirmed']);

        $this->assertSame('confirmed', $booking->fresh()->status);
        $this->assertSame(1, PaymentTransaction::count());
    }

    public function test_unpaid_booking_is_cancelled_after_hold_minutes(): void
    {
        $this->book();
        $booking = Booking::sole();

        $this->travel(14)->minutes();
        $this->artisan('payments:expire-deposits')->assertSuccessful();
        $this->assertSame('awaiting_deposit', $booking->fresh()->status);

        $this->travel(2)->minutes();
        $this->artisan('payments:expire-deposits')->assertSuccessful();

        $this->assertSame('cancelled', $booking->fresh()->status);
        $this->assertSame('expired', $booking->depositPayment->fresh()->status);
        $this->assertSame(BookingCancellation::BY_SYSTEM, $booking->cancellation->cancelled_by_type);
        $this->assertSame(1, $this->type->availableCount($booking->check_in_date->toDateString(), $booking->check_out_date->toDateString()));
    }

    public function test_money_arriving_after_auto_cancel_is_recorded_and_fully_refunded(): void
    {
        $booking = $this->awaitingDepositBooking([], ['deposit_deadline' => now()->subMinute()]);
        $this->artisan('payments:expire-deposits');
        $this->assertSame('cancelled', $booking->fresh()->status);

        $this->get(route('vnpay.ipn', $this->vnpayResult($booking->depositPayment)))->assertJson(['RspCode' => '00']);

        $booking->refresh();
        $this->assertSame('cancelled', $booking->status, 'Đơn đã hủy không được mở lại.');
        $this->assertSame(1, PaymentTransaction::where('method', 'vnpay')->count());
        $this->assertSame(300000.0, (float) $booking->cancellation->refund_amount);
        $this->assertFalse((bool) $booking->cancellation->refund_completed);
    }

    public function test_pending_and_checked_out_statuses_no_longer_exist(): void
    {
        $values = array_column(BookingStatus::cases(), 'value');

        $this->assertSame(['awaiting_deposit', 'confirmed', 'checked_in', 'completed', 'cancelled'], $values);
        $this->assertNull(BookingStatus::tryFrom('pending'));
        $this->assertNull(BookingStatus::tryFrom('checked_out'));
        $this->assertFalse(\Illuminate\Support\Facades\Route::has('host.bookings.confirm'));
        $this->assertFalse(\Illuminate\Support\Facades\Route::has('host.payments.confirm'));
        $this->assertFalse(\Illuminate\Support\Facades\Route::has('guest.payments.upload-proof'));
    }

    public function test_price_sent_by_client_is_ignored(): void
    {
        $this->book(overrides: ['room_price' => 1000, 'total_price' => 2000, 'deposit_amount' => 1]);

        $booking = Booking::sole();
        $this->assertSame(500000.0, (float) $booking->room_price);
        $this->assertSame(1000000.0, (float) $booking->total_price);
        $this->assertSame(300000.0, (float) $booking->deposit_amount);
        $this->assertSame('30000000', $this->queryOf(app(VnpayService::class)->createPaymentUrl($booking->depositPayment, '127.0.0.1'))['vnp_Amount']);
    }

    public function test_last_room_cannot_be_held_by_two_guests(): void
    {
        $other = User::factory()->create(['role' => 'guest']);

        $this->book()->assertRedirect();
        $this->book($other)->assertSessionHasErrors('room');

        $this->assertSame(1, Booking::count());
        $this->assertStringContainsString('đã hết phòng', session('errors')->first('room'));
    }

    public function test_guest_may_hold_at_most_three_unpaid_bookings(): void
    {
        Room::factory()->ofType($this->type)->count(3)->create();

        foreach (range(1, 3) as $index) {
            $this->book(overrides: ['check_in_date' => today()->addDays($index * 3)->toDateString(), 'check_out_date' => today()->addDays($index * 3 + 1)->toDateString()]);
        }

        $this->book(overrides: ['check_in_date' => today()->addDays(20)->toDateString(), 'check_out_date' => today()->addDays(21)->toDateString()])
            ->assertSessionHasErrors('room');

        $this->assertSame(3, Booking::count());
        $this->assertStringContainsString('3 đơn chờ thanh toán cọc', session('errors')->first('room'));
    }

    public function test_ipn_needs_no_login_and_no_csrf_token(): void
    {
        $booking = $this->awaitingDepositBooking();

        $this->assertGuest();
        $this->get(route('vnpay.ipn', $this->vnpayResult($booking->depositPayment)))->assertOk()->assertJson(['RspCode' => '00']);
    }
}

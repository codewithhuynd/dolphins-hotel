<?php

namespace Tests\Feature\Payment;

use App\Models\Booking;
use App\Models\BookingCancellation;
use App\Models\PaymentMethod;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\InteractsWithVnpay;
use Tests\TestCase;

class PaymentProofTest extends TestCase
{
    use InteractsWithVnpay;
    use RefreshDatabase;

    public function test_guest_can_no_longer_upload_payment_proof(): void
    {
        Storage::fake('local');
        $booking = $this->awaitingDepositBooking();
        $payment = $booking->depositPayment;

        $this->assertFalse(Route::has('guest.payments.upload-proof'));

        $this->actingAs($booking->user)
            ->post('/payments/'.$payment->id.'/upload-proof', ['proof_image' => UploadedFile::fake()->image('proof.jpg')])
            ->assertNotFound();

        $this->assertSame('unpaid', $payment->fresh()->status);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_old_payment_page_redirects_to_booking_with_vnpay_retry(): void
    {
        $booking = $this->awaitingDepositBooking();

        $this->actingAs($booking->user)
            ->get(route('guest.payments.show', $booking->depositPayment))
            ->assertRedirect(route('guest.bookings.show', $booking));

        $this->get(route('guest.bookings.show', $booking))
            ->assertSee('Thanh toán lại qua VNPay')
            ->assertDontSee('Tải lên ảnh minh chứng')
            ->assertDontSee('payment_method_id', false);
    }

    public function test_expired_hold_shows_no_retry_button(): void
    {
        $booking = $this->awaitingDepositBooking([], ['deposit_deadline' => now()->subMinute()]);

        $this->actingAs($booking->user)->get(route('guest.bookings.show', $booking))
            ->assertSee('Hết hạn')
            ->assertDontSee('Thanh toán lại qua VNPay');
    }

    public function test_payment_methods_are_counter_only(): void
    {
        $host = User::factory()->create(['role' => 'host']);

        foreach (['momo', 'vnpay'] as $type) {
            $this->actingAs($host)->post(route('host.payment-methods.store'), ['name' => 'Ví '.$type, 'type' => $type])
                ->assertSessionHasErrors('type');
        }

        $this->assertSame(['bank_transfer', 'cash'], array_keys(PaymentMethod::TYPES));
    }

    public function test_payments_table_has_no_proof_or_method_columns(): void
    {
        $columns = \Illuminate\Support\Facades\Schema::getColumnListing('payments');

        $this->assertNotContains('proof_image', $columns);
        $this->assertNotContains('payment_method', $columns);
        $this->assertNotContains('type', $columns);
        $this->assertContains('gateway_txn_ref', $columns);
        $this->assertContains('amount', $columns);
    }

    public function test_refund_proof_is_private_and_only_visible_to_owner_and_staff(): void
    {
        Storage::fake('public');
        Storage::fake('local');

        $booking = Booking::factory()->create(['status' => 'cancelled']);
        Storage::disk('local')->put('refund_proofs/proof.jpg', 'image-bytes');
        $cancellation = BookingCancellation::create([
            'booking_id' => $booking->id,
            'cancelled_by_type' => 'host',
            'reason' => 'Phòng hỏng',
            'refund_amount' => 300000,
            'refund_completed' => true,
            'refund_proof_image' => 'refund_proofs/proof.jpg',
            'cancelled_at' => now(),
        ]);

        $host = User::factory()->create(['role' => 'host']);
        $stranger = User::factory()->create(['role' => 'guest']);

        $this->get(route('files.refund-proof', $cancellation))->assertRedirect(route('login'));
        $this->actingAs($stranger)->get(route('files.refund-proof', $cancellation))->assertForbidden();
        $this->actingAs($booking->user)->get(route('files.refund-proof', $cancellation))->assertOk();
        $this->actingAs($host)->get(route('files.refund-proof', $cancellation))->assertOk();

        Storage::disk('public')->assertMissing('refund_proofs/proof.jpg');
    }

    public function test_legacy_proof_on_public_disk_is_still_served(): void
    {
        Storage::fake('public');
        Storage::fake('local');

        $booking = Booking::factory()->create(['status' => 'cancelled']);
        Storage::disk('public')->put('refund_proofs/old.png', 'image-bytes');
        $cancellation = BookingCancellation::create([
            'booking_id' => $booking->id,
            'cancelled_by_user_id' => $booking->user_id,
            'cancelled_by_type' => 'guest',
            'reason' => 'Đổi lịch trình',
            'refund_completed' => true,
            'refund_proof_image' => 'refund_proofs/old.png',
            'cancelled_at' => now(),
        ]);

        $this->actingAs($booking->user)->get(route('files.refund-proof', $cancellation))->assertOk();
    }
}

<?php

namespace Tests\Feature\Payment;

use App\Models\Booking;
use App\Models\BookingCancellation;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\Room;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PaymentProofTest extends TestCase
{
    use RefreshDatabase;

    public function test_cash_payment_does_not_require_proof_image(): void
    {
        Storage::fake('public');
        Storage::fake('local');

        $user = User::factory()->create([
            'role' => 'guest',
        ]);

        $room = Room::factory()->create([
            'room_code' => 'R-001',
            'room_name' => 'Deluxe',
            'description' => 'Test room',
            'price' => 100,
            'capacity' => 2,
            'status' => 'available',
        ]);

        $booking = Booking::create([
            'booking_code' => 'BK-TEST',
            'user_id' => $user->id,
            'room_id' => $room->id,
            'check_in_date' => now()->addDay(),
            'check_out_date' => now()->addDays(2),
            'guest_count' => 1,
            'contact_name' => 'Guest',
            'contact_phone' => '0900000000',
            'contact_email' => 'guest@example.com',
            'room_price' => 100,
            'total_price' => 100,
            'deposit_amount' => 30,
            'note' => null,
            'status' => 'pending',
            'booked_at' => now(),
        ]);

        $paymentMethod = PaymentMethod::create([
            'name' => 'Cash',
            'type' => 'cash',
            'is_active' => true,
        ]);

        $payment = Payment::create([
            'booking_id' => $booking->id,
            'type' => 'deposit',
            'transaction_code' => 'DEP-TEST',
            'deposit_amount' => 30,
            'payment_method' => 'cash',
            'status' => 'unpaid',
            'deposit_deadline' => now()->addDay(),
        ]);

        $response = $this
            ->actingAs($user)
            ->post(route('guest.payments.upload-proof', $payment), [
                'payment_method_id' => $paymentMethod->id,
            ]);

        $response->assertRedirect(route('guest.bookings.index'));
        $response->assertSessionHas('success');

        $payment->refresh();

        $this->assertNull($payment->proof_image);
        $this->assertSame('cash', $payment->payment_method);
        $this->assertSame('pending_cash', $payment->status);
    }

    public function test_bank_transfer_proof_is_saved_with_banking_method(): void
    {
        Storage::fake('public');
        Storage::fake('local');

        $booking = Booking::factory()->create(['status' => 'awaiting_deposit']);
        $payment = Payment::factory()->create([
            'booking_id' => $booking->id,
            'type' => 'deposit',
            'payment_method' => 'cash',
            'status' => 'unpaid',
            'deposit_deadline' => now()->addDay(),
        ]);
        // Đúng loại mà Host tạo trên giao diện (PaymentMethod::TYPES).
        $method = PaymentMethod::create(['name' => 'Vietcombank', 'type' => 'bank_transfer', 'is_active' => true]);

        $this->actingAs($booking->user)
            ->post(route('guest.payments.upload-proof', $payment), [
                'payment_method_id' => $method->id,
                'proof_image' => UploadedFile::fake()->image('proof.jpg'),
            ])
            ->assertRedirect(route('guest.bookings.index'))
            ->assertSessionHas('success');

        $payment->refresh();

        $this->assertSame('banking', $payment->payment_method);
        $this->assertSame('pending', $payment->status);
        $this->assertNotNull($payment->proof_image);
    }

    public function test_non_cash_payment_still_requires_proof_image(): void
    {
        Storage::fake('public');
        Storage::fake('local');

        $user = User::factory()->create([
            'role' => 'guest',
        ]);

        $room = Room::factory()->create([
            'room_code' => 'R-002',
            'room_name' => 'Suite',
            'description' => 'Test room',
            'price' => 150,
            'capacity' => 2,
            'status' => 'available',
        ]);

        $booking = Booking::create([
            'booking_code' => 'BK-TEST-2',
            'user_id' => $user->id,
            'room_id' => $room->id,
            'check_in_date' => now()->addDay(),
            'check_out_date' => now()->addDays(2),
            'guest_count' => 1,
            'contact_name' => 'Guest',
            'contact_phone' => '0900000001',
            'contact_email' => 'guest2@example.com',
            'room_price' => 150,
            'total_price' => 150,
            'deposit_amount' => 45,
            'note' => null,
            'status' => 'pending',
            'booked_at' => now(),
        ]);

        $paymentMethod = PaymentMethod::create([
            'name' => 'Bank Transfer',
            'type' => 'banking',
            'is_active' => true,
        ]);

        $payment = Payment::create([
            'booking_id' => $booking->id,
            'type' => 'deposit',
            'transaction_code' => 'DEP-TEST-2',
            'deposit_amount' => 45,
            'payment_method' => 'banking',
            'status' => 'unpaid',
            'deposit_deadline' => now()->addDay(),
        ]);

        $response = $this
            ->actingAs($user)
            ->post(route('guest.payments.upload-proof', $payment), [
                'payment_method_id' => $paymentMethod->id,
            ]);

        $response->assertSessionHasErrors('proof_image');
    }

    public function test_guest_cannot_upload_proof_for_expired_payment(): void
    {
        Storage::fake('public');
        Storage::fake('local');

        $booking = Booking::factory()->create(['status' => 'cancelled']);
        $payment = Payment::factory()->create(['booking_id' => $booking->id, 'status' => 'expired']);
        $method = PaymentMethod::create(['name' => 'Bank', 'type' => 'banking', 'is_active' => true]);

        $this->actingAs($booking->user)
            ->post(route('guest.payments.upload-proof', $payment), [
                'payment_method_id' => $method->id,
                'proof_image' => UploadedFile::fake()->image('proof.jpg'),
            ])
            ->assertSessionHas('error');

        $this->assertSame('expired', $payment->fresh()->status);
    }

    public function test_guest_cannot_use_inactive_payment_method(): void
    {
        Storage::fake('public');
        Storage::fake('local');

        $booking = Booking::factory()->create(['status' => 'awaiting_deposit']);
        $payment = Payment::factory()->create(['booking_id' => $booking->id]);
        $method = PaymentMethod::create(['name' => 'Old bank', 'type' => 'banking', 'is_active' => false]);

        $this->actingAs($booking->user)
            ->post(route('guest.payments.upload-proof', $payment), [
                'payment_method_id' => $method->id,
                'proof_image' => UploadedFile::fake()->image('proof.jpg'),
            ])
            ->assertSessionHasErrors('payment_method_id');

        $this->assertSame('unpaid', $payment->fresh()->status);
    }

    public function test_reuploading_proof_deletes_previous_image(): void
    {
        Storage::fake('public');
        Storage::fake('local');

        $booking = Booking::factory()->create(['status' => 'awaiting_deposit']);
        $payment = Payment::factory()->create(['booking_id' => $booking->id]);
        $method = PaymentMethod::create(['name' => 'Bank', 'type' => 'banking', 'is_active' => true]);

        $upload = fn () => $this->actingAs($booking->user)
            ->post(route('guest.payments.upload-proof', $payment), [
                'payment_method_id' => $method->id,
                'proof_image' => UploadedFile::fake()->image('proof.jpg'),
            ]);

        $upload();
        $firstPath = $payment->fresh()->proof_image;
        $upload();

        Storage::disk('local')->assertMissing($firstPath);
        Storage::disk('local')->assertExists($payment->fresh()->proof_image);
    }

    public function test_payment_proof_is_private_and_only_visible_to_owner_and_host(): void
    {
        Storage::fake('public');
        Storage::fake('local');

        $booking = Booking::factory()->create();
        Storage::disk('local')->put('payment_proofs/proof.jpg', 'image-bytes');
        $payment = Payment::factory()->create(['booking_id' => $booking->id, 'status' => 'pending', 'proof_image' => 'payment_proofs/proof.jpg']);

        $host = User::factory()->create(['role' => 'host']);
        $stranger = User::factory()->create(['role' => 'guest']);

        $this->get(route('files.payment-proof', $payment))->assertRedirect(route('login'));
        $this->actingAs($stranger)->get(route('files.payment-proof', $payment))->assertForbidden();
        $this->actingAs($booking->user)->get(route('files.payment-proof', $payment))->assertOk();
        $this->actingAs($host)->get(route('files.payment-proof', $payment))->assertOk();

        Storage::disk('public')->assertMissing('payment_proofs/proof.jpg');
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

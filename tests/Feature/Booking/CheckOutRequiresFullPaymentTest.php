<?php

namespace Tests\Feature\Booking;

use App\Models\Booking;
use App\Models\Payment;
use App\Models\PaymentTransaction;
use App\Models\Room;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CheckOutRequiresFullPaymentTest extends TestCase
{
    use RefreshDatabase;

    private User $receptionist;

    private Booking $booking;

    protected function setUp(): void
    {
        parent::setUp();

        $this->receptionist = User::factory()->create(['role' => 'receptionist']);

        $this->booking = Booking::factory()->create([
            'booking_code' => 'BK-CHECKOUT1',
            'room_id' => Room::factory()->create(['status' => 'occupied']),
            'status' => 'checked_in',
            'total_price' => 1000000,
            'deposit_amount' => 300000,
            'check_in_date' => today()->subDay()->toDateString(),
            'check_out_date' => today()->addDay()->toDateString(),
        ]);

        Payment::factory()->create(['booking_id' => $this->booking->id, 'type' => 'deposit', 'deposit_amount' => 300000, 'status' => 'paid']);
    }

    private function checkOut()
    {
        return $this->actingAs($this->receptionist)
            ->from(route('host.bookings.show', $this->booking))
            ->post(route('host.bookings.check-out', $this->booking));
    }

    public function test_check_out_is_blocked_while_guest_still_owes(): void
    {
        $this->checkOut()
            ->assertRedirect(route('host.bookings.show', $this->booking))
            ->assertSessionHas('error', 'Khách còn phải trả 700.000 VND. Vui lòng thu tiền trước khi trả phòng.');

        $this->assertSame('checked_in', $this->booking->fresh()->status);
        $this->assertSame('occupied', $this->booking->room->fresh()->status);
        $this->assertSame(0, Payment::where('type', 'final')->count());
    }

    public function test_booking_detail_locks_check_out_and_links_to_payment_page(): void
    {
        $this->actingAs($this->receptionist)->get(route('host.bookings.show', $this->booking))
            ->assertOk()
            ->assertSee('Khách còn phải trả <strong>700.000 VND</strong>. Vui lòng thu tiền trước khi trả phòng.', false)
            ->assertSee('href="'.route('host.payments.record', $this->booking).'"', false)
            ->assertSee('title="Khách chưa thanh toán đủ"', false);
    }

    public function test_partial_payment_is_still_blocked_with_updated_amount(): void
    {
        $this->collect(500000);

        $this->checkOut()->assertSessionHas('error', 'Khách còn phải trả 200.000 VND. Vui lòng thu tiền trước khi trả phòng.');
        $this->assertSame('checked_in', $this->booking->fresh()->status);
    }

    public function test_check_out_after_full_payment_completes_booking(): void
    {
        $this->collect(700000);

        $this->actingAs($this->receptionist)->get(route('host.bookings.show', $this->booking))
            ->assertDontSee('Vui lòng thu tiền trước khi trả phòng.')
            ->assertDontSee('title="Khách chưa thanh toán đủ"', false);

        $this->checkOut()
            ->assertSessionHas('success', 'Check-out thành công. Đặt phòng đã hoàn tất, phòng chuyển sang trạng thái dọn phòng.'
                .' Khách trả phòng sớm: các đêm còn lại đã được mở cho khách khác đặt.');

        $this->assertSame('completed', $this->booking->fresh()->status);
        $this->assertSame('cleaning', $this->booking->room->fresh()->status);
        $this->assertSame(0, Payment::where('type', 'final')->count());
    }

    private function collect(int $amount): void
    {
        $this->actingAs($this->receptionist)->post(route('host.payments.record.store', $this->booking), [
            'method' => 'cash',
            'amount' => (string) $amount,
            'idempotency_key' => 'key-'.uniqid(),
            'received_confirmed' => '1',
            'action' => 'confirm',
        ])->assertSessionHas('success');

        $this->assertSame($amount, (int) PaymentTransaction::where('amount', $amount)->value('amount'));
    }
}

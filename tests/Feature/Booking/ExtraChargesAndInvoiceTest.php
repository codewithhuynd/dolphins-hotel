<?php

namespace Tests\Feature\Booking;

use App\Models\Booking;
use App\Models\BookingCharge;
use App\Models\Payment;
use App\Models\Room;
use App\Models\User;
use App\Services\PaymentRecordingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class ExtraChargesAndInvoiceTest extends TestCase
{
    use RefreshDatabase;

    private User $receptionist;

    private Booking $booking;

    protected function setUp(): void
    {
        parent::setUp();

        $this->receptionist = User::factory()->create(['role' => 'receptionist', 'full_name' => 'Lễ Tân Lan']);
        $this->booking = Booking::factory()->create([
            'booking_code' => 'BK-CHARGE01',
            'room_id' => Room::factory()->create(['status' => 'occupied']),
            'status' => 'checked_in',
            'total_price' => 1000000,
            'deposit_amount' => 300000,
            'check_in_date' => today()->subDay()->toDateString(),
            'check_out_date' => today()->toDateString(),
        ]);
        Payment::factory()->create(['booking_id' => $this->booking->id, 'amount' => 1000000, 'status' => 'paid', 'paid_at' => now()]);
    }

    private function addCharge(array $overrides = [])
    {
        return $this->actingAs($this->receptionist)
            ->from(route('host.bookings.show', $this->booking))
            ->post(route('host.bookings.charges.store', $this->booking), array_merge([
                'description' => 'Minibar', 'quantity' => 2, 'unit_price' => '75.000', 'note' => 'Nước suối, bia',
            ], $overrides));
    }

    public function test_staff_adds_charge_and_amount_is_computed_on_server(): void
    {
        $this->addCharge(['amount' => 1])->assertSessionHas('success');

        $charge = BookingCharge::sole();
        $this->assertSame(150000.0, (float) $charge->amount);
        $this->assertSame($this->receptionist->id, $charge->created_by_user_id);
        $this->assertSame(150000.0, (float) $this->booking->fresh()->extra_charges_total);
        $this->assertSame(1150000.0, $this->booking->fresh()->grandTotal());
        $this->assertSame(150000.0, $this->booking->fresh()->remainingToPay());
    }

    public function test_invalid_charge_is_rejected(): void
    {
        $this->addCharge(['description' => '', 'quantity' => 0, 'unit_price' => 'abc'])
            ->assertSessionHasErrorsIn('charge', ['description', 'quantity', 'unit_price']);

        $this->assertSame(0, BookingCharge::count());
    }

    public function test_charges_only_while_guest_is_staying(): void
    {
        $this->booking->update(['status' => 'confirmed']);

        $this->addCharge()->assertSessionHas('error', 'Chỉ thêm dịch vụ phát sinh khi khách đang lưu trú.');
        $this->assertSame(0, BookingCharge::count());
    }

    public function test_check_out_is_blocked_until_charges_are_paid(): void
    {
        $this->addCharge();

        $this->post(route('host.bookings.check-out', $this->booking))
            ->assertSessionHas('error', 'Khách còn phải trả 150.000 VND. Vui lòng thu tiền trước khi trả phòng.');
        $this->assertSame('checked_in', $this->booking->fresh()->status);

        app(PaymentRecordingService::class)->record($this->booking, [
            'amount' => 150000, 'method' => 'cash', 'idempotency_key' => (string) Str::uuid(),
        ], $this->receptionist->id);

        $this->post(route('host.bookings.check-out', $this->booking))->assertSessionHas('success');
        $this->assertSame('completed', $this->booking->fresh()->status);
    }

    public function test_unpaid_charge_can_be_removed_but_paid_one_cannot(): void
    {
        $this->addCharge();
        $charge = BookingCharge::sole();

        $this->delete(route('host.bookings.charges.destroy', [$this->booking, $charge]))->assertSessionHas('success');
        $this->assertSame(0, BookingCharge::count());
        $this->assertSame(0.0, (float) $this->booking->fresh()->extra_charges_total);

        $this->addCharge();
        $charge = BookingCharge::sole();
        app(PaymentRecordingService::class)->record($this->booking, [
            'amount' => 150000, 'method' => 'cash', 'idempotency_key' => (string) Str::uuid(),
        ], $this->receptionist->id);

        $this->delete(route('host.bookings.charges.destroy', [$this->booking, $charge]))
            ->assertSessionHas('error', 'Dịch vụ "Minibar" đã được khách thanh toán, không thể xoá.');
        $this->assertSame(1, BookingCharge::count());
    }

    public function test_charge_of_another_booking_cannot_be_deleted_through_this_one(): void
    {
        $other = Booking::factory()->create(['status' => 'checked_in']);
        $charge = $other->charges()->create(['description' => 'Giặt ủi', 'quantity' => 1, 'unit_price' => 50000, 'amount' => 50000]);

        $this->actingAs($this->receptionist)->delete(route('host.bookings.charges.destroy', [$this->booking, $charge]))->assertNotFound();
        $this->assertSame(1, BookingCharge::count());
    }

    public function test_invoice_lists_room_charges_payments_and_balance(): void
    {
        $this->addCharge();

        $this->get(route('host.bookings.invoice', $this->booking))
            ->assertOk()
            // Đổi tên theo nhận xét: chứng từ nội bộ là "Phiếu thanh toán", không phải hóa đơn GTGT (trước đây là "HÓA ĐƠN LƯU TRÚ").
            ->assertSee('PHIẾU THANH TOÁN')
            ->assertSee('Không phải hóa đơn GTGT')
            ->assertDontSee('HÓA ĐƠN LƯU TRÚ')
            ->assertSee('TẠM TÍNH')
            ->assertSee('Minibar')
            ->assertSee('150.000')
            ->assertSee('1.150.000 VND')
            ->assertSee('Đã thanh toán');

        $this->get(route('host.bookings.show', $this->booking))
            ->assertSee('Dịch vụ phát sinh')
            ->assertSee('Xem phiếu thanh toán tạm tính');
    }

    public function test_guest_sees_own_invoice_and_charges(): void
    {
        $this->addCharge();
        $guest = $this->booking->user;

        $this->actingAs($guest)->get(route('guest.bookings.show', $this->booking))->assertSee('Dịch vụ phát sinh')->assertSee('1.150.000 VND');
        $this->get(route('guest.bookings.invoice', $this->booking))->assertOk()->assertSee('Minibar');
    }

    public function test_invoice_not_available_before_check_in(): void
    {
        $booking = Booking::factory()->create(['status' => 'confirmed']);

        $this->actingAs($this->receptionist)->get(route('host.bookings.invoice', $booking))
            ->assertRedirect(route('host.bookings.show', $booking))
            ->assertSessionHas('error', 'Hoá đơn chỉ có sau khi khách đã nhận phòng.');
    }
}

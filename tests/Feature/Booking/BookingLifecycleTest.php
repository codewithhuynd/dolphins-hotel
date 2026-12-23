<?php

namespace Tests\Feature\Booking;

use App\Models\Booking;
use App\Models\Payment;
use App\Models\Room;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithVnpay;
use Tests\TestCase;

class BookingLifecycleTest extends TestCase
{
    use InteractsWithVnpay;
    use RefreshDatabase;

    /**
     * Luồng mới: không còn bước nhân viên xác nhận. Khách thanh toán cọc qua VNPay -> đơn tự "Đã xác nhận"
     * -> lễ tân xếp phòng -> check-in -> thu nốt tiền -> check-out (hoàn tất, không còn trạng thái "Đã check-out").
     */
    public function test_vnpay_deposit_confirms_then_staff_checks_in_and_out(): void
    {
        $host = User::factory()->create(['role' => 'host']);
        $room = Room::factory()->create();
        $booking = $this->awaitingDepositBooking([
            'room_type_id' => $room->room_type_id,
            'check_in_date' => today()->toDateString(),
            'check_out_date' => today()->addDays(2)->toDateString(),
        ]);

        $this->get(route('vnpay.ipn', $this->vnpayResult($booking->depositPayment)))->assertJson(['RspCode' => '00']);
        $booking->refresh();
        $this->assertSame('confirmed', $booking->status);
        $this->assertSame('paid', $booking->depositPayment->status);

        // Khách chỉ đặt loại phòng: lễ tân phải xếp phòng trước khi check-in.
        $this->assertNull($booking->assigned_at);
        $booking->update(['room_id' => $room->id, 'assigned_at' => now()]);
        $this->actingAs($host)->post(route('host.check-in.store', $booking), $this->checkInData($booking))->assertSessionHas('success');
        $this->assertSame('checked_in', $booking->fresh()->status);
        $this->assertSame('occupied', $room->fresh()->status);

        $this->post(route('host.payments.record.store', $booking), [
            'amount' => (int) $booking->fresh()->remainingToPay(),
            'method' => 'cash',
            'received_confirmed' => '1',
            'idempotency_key' => 'lifecycle-final',
            'action' => 'confirm',
        ])->assertSessionHas('success');

        $this->post(route('host.bookings.check-out', $booking))->assertRedirect();
        $this->assertSame('completed', $booking->fresh()->status);
        $this->assertSame('cleaning', $room->fresh()->status);
    }

    public function test_host_cannot_check_in_booking_before_deposit_is_paid(): void
    {
        $host = User::factory()->create(['role' => 'host']);
        $room = Room::factory()->create();
        $booking = $this->awaitingDepositBooking([
            'room_id' => $room->id,
            'assigned_at' => now(),
            'check_in_date' => today()->toDateString(),
            'check_out_date' => today()->addDays(2)->toDateString(),
        ]);

        $this->actingAs($host)->post(route('host.check-in.store', $booking), $this->checkInData($booking))->assertSessionHasErrors('booking');

        $this->assertSame('awaiting_deposit', $booking->fresh()->status);
        $this->assertSame('available', $room->fresh()->status);
    }

    public function test_host_cannot_check_in_before_check_in_date(): void
    {
        $host = User::factory()->create(['role' => 'host']);
        $booking = Booking::factory()->create(['status' => 'confirmed']);
        Payment::factory()->create(['booking_id' => $booking->id, 'status' => 'paid']);

        $booking->update(['assigned_at' => now()]);

        $this->actingAs($host)->post(route('host.check-in.store', $booking), $this->checkInData($booking))
            ->assertSessionHasErrors(['booking' => 'Chưa đến ngày nhận phòng ('.$booking->check_in_date->format('d/m/Y').').']);

        $this->assertSame('confirmed', $booking->fresh()->status);
    }
}

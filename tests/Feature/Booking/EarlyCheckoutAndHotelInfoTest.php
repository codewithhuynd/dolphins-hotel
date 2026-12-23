<?php

namespace Tests\Feature\Booking;

use App\Models\Booking;
use App\Models\HotelSetting;
use App\Models\Payment;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Giai đoạn 6 - Trả phòng sớm (QĐ14), phiếu thanh toán và thông tin khách sạn.
 */
class EarlyCheckoutAndHotelInfoTest extends TestCase
{
    use RefreshDatabase;

    private User $receptionist;

    private Booking $booking;

    protected function setUp(): void
    {
        parent::setUp();

        $this->receptionist = User::factory()->create(['role' => 'receptionist']);
        $type = RoomType::factory()->create(['name' => 'Standard', 'price' => 500000]);
        $room = Room::factory()->ofType($type)->create(['room_code' => 'S101', 'status' => 'occupied']);

        // Đặt 4 đêm (hôm kia → +2), khách trả phòng hôm nay.
        $this->booking = Booking::factory()->create([
            'booking_code' => 'BK-TRASOM01',
            'room_type_id' => $type->id,
            'room_id' => $room->id,
            'assigned_at' => now()->subDays(3),
            'status' => 'checked_in',
            'room_price' => 500000,
            'total_price' => 2000000,
            'deposit_amount' => 600000,
            'check_in_date' => today()->subDays(2)->toDateString(),
            'check_out_date' => today()->addDays(2)->toDateString(),
        ]);
        Payment::factory()->create(['booking_id' => $this->booking->id, 'amount' => 2000000, 'status' => 'paid', 'paid_at' => now()]);
    }

    public function test_qd14_early_checkout_cuts_date_keeps_total_and_shows_on_slip(): void
    {
        $this->actingAs($this->receptionist)->post(route('host.bookings.check-out', $this->booking))
            ->assertSessionHas('success', fn ($m) => str_contains($m, 'trả phòng sớm'));

        $booking = $this->booking->fresh();
        $this->assertSame('completed', $booking->status);
        $this->assertTrue($booking->check_out_date->isToday());
        $this->assertSame(today()->addDays(2)->toDateString(), $booking->original_check_out_date->toDateString());
        $this->assertEquals(2000000, (float) $booking->total_price, 'Trả phòng sớm không giảm tiền phòng.');
        $this->assertEquals(0, $booking->remainingToPay());

        $this->actingAs($this->receptionist)->get(route('host.bookings.invoice', $booking))
            ->assertOk()
            ->assertSee('PHIẾU THANH TOÁN')
            ->assertSee('Không phải hóa đơn GTGT')
            ->assertSee('Trả phòng sớm ngày '.today()->format('d/m/Y'))
            ->assertSee('đặt đến '.today()->addDays(2)->format('d/m/Y'))
            ->assertSee('không giảm tiền phòng')
            ->assertSee('2.000.000');
    }

    public function test_qd14_early_checkout_keeps_at_least_one_night(): void
    {
        $this->booking->update(['check_in_date' => today()->toDateString()]);

        $this->actingAs($this->receptionist)->post(route('host.bookings.check-out', $this->booking))->assertSessionHas('success');

        $booking = $this->booking->fresh();
        $this->assertSame(today()->addDay()->toDateString(), $booking->check_out_date->toDateString());
        $this->assertEquals(2000000, (float) $booking->total_price);
    }

    public function test_hotel_name_and_times_appear_on_slip_type_page_and_settings(): void
    {
        HotelSetting::current()->update(['hotel_name' => 'Khách sạn Cá Heo', 'check_in_time' => '13:30', 'check_out_time' => '11:00']);

        $this->actingAs($this->receptionist)->get(route('host.bookings.invoice', $this->booking))
            ->assertSee('Khách sạn Cá Heo')
            ->assertSee('Giờ nhận phòng từ 13:30, trả phòng trước 11:00');

        $this->get(route('room-types.show', $this->booking->room_type_id))
            ->assertSee('Từ 13:30 · Trước 11:00');
    }

    public function test_host_updates_hotel_name_and_times(): void
    {
        $host = User::factory()->create(['role' => 'host']);

        $this->actingAs($host)->get(route('host.hotel-settings.edit'))
            ->assertSee('Tên khách sạn')->assertSee('Giờ nhận phòng')->assertSee('Giờ trả phòng');

        $this->actingAs($host)->put(route('host.hotel-settings.update'), [
            'hotel_name' => 'Dolphins Hotel Đà Nẵng',
            'check_in_time' => '14:00',
            'check_out_time' => '12:00',
            'deposit_percent' => 30,
            'hero_title' => 'Tiêu đề',
            'hero_description' => 'Mô tả',
        ])->assertSessionHasNoErrors();

        $setting = HotelSetting::current()->fresh();
        $this->assertSame('Dolphins Hotel Đà Nẵng', $setting->displayName());
        $this->assertSame(['14:00', '12:00'], [$setting->checkInTimeLabel(), $setting->checkOutTimeLabel()]);

        $this->actingAs($host)->put(route('host.hotel-settings.update'), [
            'check_in_time' => '25:00',
            'deposit_percent' => 30,
            'hero_title' => 'Tiêu đề',
            'hero_description' => 'Mô tả',
        ])->assertSessionHasErrors(['check_in_time' => 'Giờ nhận phòng không hợp lệ (định dạng HH:MM).']);
    }
}

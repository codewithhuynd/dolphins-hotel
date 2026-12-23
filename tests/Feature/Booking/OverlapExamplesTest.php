<?php

namespace Tests\Feature\Booking;

use App\Models\Booking;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Giai đoạn 5 - Ví dụ trùng lịch theo chuẩn nửa mở [nhận phòng, trả phòng).
 *
 * Ngày tính tương đối từ hôm nay: "10→15" nghĩa là nhận phòng hôm nay + 10 ngày, trả phòng hôm nay + 15 ngày.
 * Đơn A (10→15) đã xác nhận và được xếp vào phòng duy nhất của loại; đơn mới đặt online qua màn hình khách.
 */
class OverlapExamplesTest extends TestCase
{
    use RefreshDatabase;

    private RoomType $type;

    private Room $room;

    private Booking $a;

    protected function setUp(): void
    {
        parent::setUp();

        $this->type = RoomType::factory()->create(['name' => 'Phòng Đơn Lẻ', 'capacity' => 2, 'price' => 500000]);
        $this->room = Room::factory()->ofType($this->type)->create(['room_code' => 'L101']);
        $this->a = $this->existingBooking($this->room, 10, 15, 'BK-DONA0001');
    }

    private function existingBooking(Room $room, int $from, int $to, string $code): Booking
    {
        return Booking::factory()->create([
            'booking_code' => $code,
            'room_type_id' => $room->room_type_id,
            'room_id' => $room->id,
            'assigned_at' => now(),
            'status' => 'confirmed',
            'check_in_date' => today()->addDays($from)->toDateString(),
            'check_out_date' => today()->addDays($to)->toDateString(),
        ]);
    }

    /** Một khách mới đặt loại phòng cho khoảng [from, to). */
    private function book(int $from, int $to, ?RoomType $type = null): TestResponse
    {
        $type ??= $this->type;
        $guest = User::factory()->create(['role' => 'guest']);

        return $this->actingAs($guest)
            ->from(route('guest.bookings.create', $type))
            ->post(route('guest.bookings.store', $type), [
                'check_in_date' => today()->addDays($from)->toDateString(),
                'check_out_date' => today()->addDays($to)->toDateString(),
                'guest_count' => 2,
                'contact_name' => 'Khách Mới',
                'contact_phone' => '0900000000',
                'contact_email' => 'khachmoi@example.com',
                'action' => 'confirm', // bỏ qua bước xem lại, tạo đơn ngay
            ]);
    }

    private function assertAccepted(TestResponse $response, int $from, int $to): Booking
    {
        $response->assertSessionHasNoErrors()->assertRedirectContains(config('vnpay.url'));

        return Booking::whereKeyNot($this->a->id)
            ->whereDate('check_in_date', today()->addDays($from))
            ->whereDate('check_out_date', today()->addDays($to))
            ->sole();
    }

    private function assertRejected(TestResponse $response): void
    {
        $response->assertSessionHasErrors('room');
        $this->assertSame(1, Booking::count(), 'Đơn trùng lịch không được tạo.');
    }

    public function test_10_15_vs_13_18_is_rejected(): void
    {
        // Đêm 13, 14 trùng với A.
        $this->assertRejected($this->book(13, 18));
    }

    public function test_10_15_vs_15_18_is_accepted(): void
    {
        // A trả phòng ngày 15, khách mới nhận phòng ngày 15: không trùng đêm nào.
        $this->assertAccepted($this->book(15, 18), 15, 18);
    }

    public function test_10_15_vs_8_10_is_accepted(): void
    {
        // Khách mới trả phòng ngày 10 đúng lúc A nhận phòng.
        $this->assertAccepted($this->book(8, 10), 8, 10);
    }

    public function test_10_15_vs_11_12_is_rejected(): void
    {
        // Nằm gọn bên trong khoảng của A.
        $this->assertRejected($this->book(11, 12));
    }

    public function test_10_15_vs_5_20_is_rejected(): void
    {
        // Bao trùm toàn bộ khoảng của A.
        $this->assertRejected($this->book(5, 20));
    }

    public function test_10_15_vs_14_15_is_rejected(): void
    {
        // Trùng đêm cuối cùng (đêm 14) của A.
        $this->assertRejected($this->book(14, 15));
    }

    public function test_10_15_vs_13_18_is_accepted_when_a_is_cancelled(): void
    {
        $this->a->update(['status' => 'cancelled']);

        $this->assertAccepted($this->book(13, 18), 13, 18);
    }

    public function test_10_15_vs_13_18_accepted_when_another_room_of_type_free(): void
    {
        $twoRoomType = RoomType::factory()->create(['name' => 'Phòng Đôi Hai Phòng', 'capacity' => 2, 'price' => 600000]);
        $roomA = Room::factory()->ofType($twoRoomType)->create(['room_code' => 'T201']);
        $other = Room::factory()->ofType($twoRoomType)->create(['room_code' => 'T202']);
        $this->a->update(['room_type_id' => $twoRoomType->id, 'room_id' => $roomA->id]);

        // Loại có 2 phòng, chỉ A giữ một phòng: đơn 13→18 vẫn đặt được (QĐ03 tính theo loại).
        $booking = $this->assertAccepted($this->book(13, 18, $twoRoomType), 13, 18);
        $this->assertNull($booking->room_id, 'Đơn online chỉ giữ chỗ theo loại, chưa có phòng cụ thể.');

        // Sau khi khách đặt cọc, lúc xếp phòng: phòng của A bị chặn, phòng còn lại xếp được (QĐ10).
        $booking->update(['status' => 'confirmed']);
        $staff = User::factory()->create(['role' => 'receptionist']);

        $this->assertStringContainsString('trùng thời gian', (string) $booking->fresh()->roomAssignmentProblem($roomA));
        $this->assertNull($booking->fresh()->roomAssignmentProblem($other));

        $this->actingAs($staff)->from(route('host.room-assignments.show', $booking))
            ->post(route('host.room-assignments.store', $booking), ['room_id' => $roomA->id])
            ->assertSessionHasErrors('room_id');

        $this->actingAs($staff)->post(route('host.room-assignments.store', $booking), ['room_id' => $other->id])
            ->assertSessionHas('success');
        $this->assertSame($other->id, $booking->fresh()->room_id);
    }
}

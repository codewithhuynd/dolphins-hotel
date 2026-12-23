<?php

namespace Tests\Feature\Room;

use App\Models\Booking;
use App\Models\Room;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class RoomSearchUseCaseTest extends TestCase
{
    use RefreshDatabase;

    private function search(array $criteria = [])
    {
        return $this->get(route('rooms.index', $criteria));
    }

    private function dates(int $fromDays = 3, int $toDays = 5): array
    {
        return [
            'check_in' => now()->addDays($fromDays)->toDateString(),
            'check_out' => now()->addDays($toDays)->toDateString(),
        ];
    }

    private function bookRoom(Room $room, string $status, int $fromDays = 3, int $toDays = 5): Booking
    {
        return Booking::factory()->create([
            'room_id' => $room->id,
            'user_id' => User::factory()->create()->id,
            'status' => $status,
            'check_in_date' => now()->addDays($fromDays)->toDateString(),
            'check_out_date' => now()->addDays($toDays)->toDateString(),
        ]);
    }

    public function test_steps_1_2_search_form_has_dates_and_guest_count(): void
    {
        foreach ([route('home'), route('rooms.index')] as $page) {
            $this->get($page)
                ->assertOk()
                ->assertSee('name="check_in"', false)
                ->assertSee('name="check_out"', false)
                ->assertSee('name="guests"', false);
        }
    }

    public function test_steps_3_to_8_lists_available_rooms_with_price_and_availability(): void
    {
        $room = Room::factory()->create(['room_name' => 'Phòng Biển', 'price' => 800000, 'capacity' => 2]);

        $this->search($this->dates() + ['guests' => 2])
            ->assertOk()
            ->assertSee('Phòng Biển')
            ->assertSee('800.000 VND')
            ->assertSee('Còn 1 phòng')
            ->assertSee('Tổng dự kiến 2 đêm')
            ->assertSee('1.600.000 VND')
            ->assertSee('loại phòng còn chỗ')
            ->assertDontSee($room->room_code);
    }

    public function test_step_9_detail_and_booking_links_keep_search_criteria(): void
    {
        $room = Room::factory()->create(['capacity' => 2]);
        $criteria = $this->dates() + ['guests' => 2];

        $this->search($criteria)
            ->assertSee(e(route('room-types.show', ['roomType' => $room->roomType] + $criteria)), false)
            ->assertSee(e(route('guest.bookings.create', ['roomType' => $room->roomType] + $criteria)), false);
    }

    public function test_search_without_dates_lists_room_types_with_room_count(): void
    {
        Room::factory()->create(['room_name' => 'Phòng Đang Dọn', 'status' => 'cleaning']);

        $this->search()->assertOk()->assertSee('Phòng Đang Dọn')->assertSee('Còn 1 phòng')->assertDontSee('Cleaning');
    }

    public function test_receptionist_can_search_but_sees_no_booking_button(): void
    {
        $room = Room::factory()->create(['room_name' => 'Phòng Lễ Tân Xem']);
        $receptionist = User::factory()->create(['role' => 'receptionist']);

        $this->actingAs($receptionist)
            ->get(route('rooms.index', $this->dates()))
            ->assertOk()
            ->assertSee('Phòng Lễ Tân Xem')
            ->assertDontSee(route('guest.bookings.create', $room->roomType), false);
    }

    public function test_a1_only_one_date_is_rejected(): void
    {
        $this->search(['check_in' => now()->addDays(3)->toDateString()])
            ->assertRedirect(route('rooms.index'))
            ->assertSessionHasErrors(['check_out' => 'Vui lòng chọn ngày trả phòng.']);

        $this->search(['check_out' => now()->addDays(3)->toDateString()])
            ->assertSessionHasErrors(['check_in' => 'Vui lòng chọn ngày nhận phòng.']);
    }

    public function test_a2_qd01_check_out_on_or_before_check_in_is_rejected(): void
    {
        $message = 'Khoảng thời gian lưu trú không hợp lệ: ngày trả phòng phải sau ngày nhận phòng.';

        $this->search($this->dates(5, 3))->assertSessionHasErrors(['check_out' => $message]);
        $this->search($this->dates(3, 3))->assertSessionHasErrors(['check_out' => $message]);
    }

    public function test_errors_from_home_page_search_are_shown_on_rooms_page_with_input_kept(): void
    {
        Room::factory()->create();

        $this->from(route('home'))
            ->get(route('rooms.index', $this->dates(5, 3) + ['keyword' => 'Deluxe']))
            ->assertRedirect(route('rooms.index'));

        $this->get(route('rooms.index'))
            ->assertSee('Tiêu chí tìm kiếm chưa hợp lệ')
            ->assertSee('ngày trả phòng phải sau ngày nhận phòng')
            ->assertSee('value="Deluxe"', false);
    }

    public function test_a3_qd02_invalid_or_too_many_guests_is_rejected(): void
    {
        Room::factory()->create(['capacity' => 4]);

        $this->search(['guests' => 0])->assertSessionHasErrors(['guests' => 'Số lượng khách phải từ 1 người trở lên.']);
        $this->search(['guests' => 'abc'])->assertSessionHasErrors(['guests' => 'Số lượng khách phải là số nguyên.']);
        $this->search(['guests' => 5])
            ->assertSessionHasErrors(['guests' => 'Không có loại phòng nào chứa được quá 4 khách. Vui lòng nhập số khách từ 1 đến 4.']);
    }

    public function test_qd02_only_rooms_fitting_the_guest_count_are_shown(): void
    {
        Room::factory()->create(['room_name' => 'Phòng Đơn', 'capacity' => 1]);
        Room::factory()->create(['room_name' => 'Phòng Đôi', 'capacity' => 2]);
        Room::factory()->create(['room_name' => 'Phòng Gia Đình', 'capacity' => 4]);

        $this->search(['guests' => 2])
            ->assertDontSee('Phòng Đơn')
            ->assertSee('Phòng Đôi')
            ->assertSee('Phòng Gia Đình');
    }

    public function test_a4_no_matching_room_shows_not_found_message(): void
    {
        $room = Room::factory()->create(['capacity' => 2]);
        $this->bookRoom($room, 'confirmed');

        $this->search($this->dates())
            ->assertOk()
            ->assertSee('Không tìm thấy loại phòng phù hợp')
            ->assertSee('Hãy thử đổi ngày');
    }

    public function test_a5_qd04_rooms_with_overlapping_valid_bookings_are_hidden(): void
    {
        $statuses = ['pending', 'awaiting_deposit', 'confirmed', 'checked_in'];

        foreach ($statuses as $status) {
            $room = Room::factory()->create(['room_name' => "Phòng {$status}"]);
            $this->bookRoom($room, $status, 2, 4);
        }

        $cancelled = Room::factory()->create(['room_name' => 'Phòng Đơn Bị Huỷ']);
        $this->bookRoom($cancelled, 'cancelled');

        $response = $this->search($this->dates());

        foreach ($statuses as $status) {
            $response->assertDontSee("Phòng {$status}");
        }
        $response->assertSee('Phòng Đơn Bị Huỷ');
    }

    public function test_back_to_back_stays_do_not_count_as_overlap(): void
    {
        $room = Room::factory()->create(['room_name' => 'Phòng Nối Tiếp']);
        $this->bookRoom($room, 'confirmed', 1, 3);

        $this->search($this->dates(3, 5))->assertSee('Phòng Nối Tiếp');
    }

    public function test_qd03_maintenance_rooms_are_never_listed(): void
    {
        Room::factory()->create(['room_name' => 'Phòng Bảo Trì', 'status' => 'maintenance']);

        $this->search()->assertDontSee('Phòng Bảo Trì');
        $this->search($this->dates())->assertDontSee('Phòng Bảo Trì');
    }

    public function test_qd05_room_occupied_now_is_still_available_for_later_dates(): void
    {
        Room::factory()->create(['room_name' => 'Phòng Có Khách', 'status' => 'occupied']);

        $this->search($this->dates(10, 12))->assertSee('Phòng Có Khách');
    }

    public function test_a6_system_error_shows_failure_message_instead_of_500(): void
    {
        Room::factory()->create(['capacity' => 2]);
        Schema::drop('bookings');

        $this->search($this->dates())
            ->assertOk()
            ->assertSee('Tìm kiếm thất bại do hệ thống đang gặp sự cố')
            ->assertSee('name="check_in"', false);
    }
}

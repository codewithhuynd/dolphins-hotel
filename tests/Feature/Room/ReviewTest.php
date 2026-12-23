<?php

namespace Tests\Feature\Room;

use App\Models\Booking;
use App\Models\Review;
use App\Models\Room;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReviewTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_can_review_checked_out_booking(): void
    {
        $booking = Booking::factory()->create(['status' => 'checked_out']);

        $this->actingAs($booking->user)
            ->post(route('guest.bookings.review', $booking), ['rating' => 5, 'comment' => 'Phòng rất đẹp'])
            ->assertSessionHas('success');

        $this->assertDatabaseHas('reviews', [
            'booking_id' => $booking->id,
            'room_id' => $booking->room_id,
            'user_id' => $booking->user_id,
            'rating' => 5,
            'comment' => 'Phòng rất đẹp',
        ]);
    }

    public function test_reviewing_again_updates_existing_review(): void
    {
        $booking = Booking::factory()->create(['status' => 'completed']);

        $this->actingAs($booking->user)->post(route('guest.bookings.review', $booking), ['rating' => 3]);
        $this->actingAs($booking->user)->post(route('guest.bookings.review', $booking), ['rating' => 4, 'comment' => 'Đổi ý']);

        $this->assertSame(1, Review::count());
        $this->assertSame(4, Review::first()->rating);
    }

    public function test_guest_cannot_review_booking_before_checkout(): void
    {
        $booking = Booking::factory()->create(['status' => 'confirmed']);

        $this->actingAs($booking->user)
            ->post(route('guest.bookings.review', $booking), ['rating' => 5])
            ->assertSessionHas('error');

        $this->assertSame(0, Review::count());
    }

    public function test_guest_cannot_review_someone_elses_booking(): void
    {
        $booking = Booking::factory()->create(['status' => 'checked_out']);
        $stranger = User::factory()->create(['role' => 'guest']);

        $this->actingAs($stranger)
            ->post(route('guest.bookings.review', $booking), ['rating' => 1])
            ->assertForbidden();
    }

    public function test_rating_must_be_between_one_and_five(): void
    {
        $booking = Booking::factory()->create(['status' => 'checked_out']);

        $this->actingAs($booking->user)
            ->post(route('guest.bookings.review', $booking), ['rating' => 6])
            ->assertSessionHasErrors('rating');
    }

    public function test_room_page_shows_visible_reviews_and_average(): void
    {
        $room = Room::factory()->create();
        $visible = Booking::factory()->create(['room_id' => $room->id, 'status' => 'completed']);
        $hidden = Booking::factory()->create(['room_id' => $room->id, 'status' => 'completed']);

        Review::create(['booking_id' => $visible->id, 'user_id' => $visible->user_id, 'room_id' => $room->id, 'room_type_id' => $room->room_type_id, 'rating' => 4, 'comment' => 'Nhận xét hiển thị']);
        Review::create(['booking_id' => $hidden->id, 'user_id' => $hidden->user_id, 'room_id' => $room->id, 'room_type_id' => $room->room_type_id, 'rating' => 1, 'comment' => 'Nhận xét bị ẩn', 'is_hidden' => true]);

        // Đánh giá hiển thị theo loại phòng; đường dẫn cũ /rooms/{room} chuyển hướng sang trang loại phòng.
        $this->get(route('rooms.show', $room))->assertRedirect(route('room-types.show', $room->room_type_id));

        $this->get(route('room-types.show', $room->roomType))
            ->assertOk()
            ->assertSee('Nhận xét hiển thị')
            ->assertDontSee('Nhận xét bị ẩn')
            ->assertSee('4.0');
    }

    public function test_host_can_hide_and_unhide_review(): void
    {
        $host = User::factory()->create(['role' => 'host']);
        $booking = Booking::factory()->create(['status' => 'completed']);
        $review = Review::create(['booking_id' => $booking->id, 'user_id' => $booking->user_id, 'room_id' => $booking->room_id, 'rating' => 2]);

        $this->actingAs($host)->post(route('host.reviews.toggle', $review))->assertSessionHas('success');
        $this->assertTrue($review->fresh()->is_hidden);

        $this->actingAs($host)->post(route('host.reviews.toggle', $review));
        $this->assertFalse($review->fresh()->is_hidden);

        $this->actingAs($host)->get(route('host.reviews.index'))->assertOk()->assertSee($booking->booking_code);
    }

    public function test_guest_cannot_access_host_review_management(): void
    {
        $guest = User::factory()->create(['role' => 'guest']);

        $this->actingAs($guest)->get(route('host.reviews.index'))->assertForbidden();
    }

    public function test_guest_pages_show_review_form_only_after_checkout(): void
    {
        $done = Booking::factory()->create(['status' => 'checked_out']);
        $upcoming = Booking::factory()->create(['user_id' => $done->user_id, 'status' => 'confirmed']);

        $this->actingAs($done->user)
            ->get(route('guest.bookings.show', $done))
            ->assertOk()
            ->assertSee('action="'.route('guest.bookings.review', $done).'"', false);

        $this->actingAs($done->user)
            ->get(route('guest.bookings.show', $upcoming))
            ->assertOk()
            ->assertDontSee('action="'.route('guest.bookings.review', $upcoming).'"', false);

        $this->actingAs($done->user)
            ->get(route('guest.bookings.index'))
            ->assertOk()
            ->assertSee('Đánh giá kỳ nghỉ');
    }
}

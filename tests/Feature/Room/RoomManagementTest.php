<?php

namespace Tests\Feature\Room;

use App\Models\Room;
use App\Models\RoomType;
use App\Models\RoomTypeImage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class RoomManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_host_can_mark_cleaning_or_maintenance_room_available(): void
    {
        $host = User::factory()->create(['role' => 'host']);

        foreach (['cleaning', 'maintenance'] as $status) {
            $room = Room::factory()->create(['status' => $status]);

            $this->actingAs($host)
                ->post(route('host.rooms.available', $room))
                ->assertRedirect(route('host.rooms.index'));

            $this->assertSame('available', $room->fresh()->status);
        }
    }

    public function test_room_edit_form_preselects_current_status(): void
    {
        $host = User::factory()->create(['role' => 'host']);
        $room = Room::factory()->create(['status' => 'available']);

        $this->actingAs($host)
            ->get(route('host.rooms.edit', $room))
            ->assertOk()
            ->assertSee('value="available" selected', false);
    }

    public function test_room_status_must_be_valid(): void
    {
        $host = User::factory()->create(['role' => 'host']);

        $this->actingAs($host)
            ->post(route('host.rooms.store'), [
                'room_code' => 'P999',
                'room_type_id' => RoomType::factory()->create()->id,
                'floor' => 1,
                'status' => 'booked',
            ])
            ->assertSessionHasErrors('status');

        $this->assertSame(0, Room::count());
    }

    public function test_first_uploaded_image_becomes_main_and_deleting_main_promotes_next(): void
    {
        Storage::fake('public');
        $host = User::factory()->create(['role' => 'host']);
        $type = RoomType::factory()->create();

        $this->actingAs($host)->post(route('host.room-types.images.store', $type), [
            'images' => [UploadedFile::fake()->image('a.jpg'), UploadedFile::fake()->image('b.jpg')],
        ]);

        [$first, $second] = RoomTypeImage::where('room_type_id', $type->id)->orderBy('id')->get();
        $this->assertTrue($first->is_main);
        $this->assertFalse($second->is_main);

        $this->actingAs($host)->delete(route('host.room-type-images.destroy', $first));

        $this->assertTrue($second->fresh()->is_main);
    }
}

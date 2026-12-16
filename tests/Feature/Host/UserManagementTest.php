<?php

namespace Tests\Feature\Host;

use App\Models\Booking;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UserManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_host_cannot_delete_user_with_booking_history(): void
    {
        $host = User::factory()->create(['role' => 'host']);
        $booking = Booking::factory()->create(['status' => 'completed']);

        $this->actingAs($host)
            ->delete(route('host.users.destroy', $booking->user_id))
            ->assertSessionHasErrors();

        $this->assertDatabaseHas('users', ['id' => $booking->user_id]);
        $this->assertDatabaseHas('bookings', ['id' => $booking->id]);
    }

    public function test_host_can_delete_user_without_bookings(): void
    {
        $host = User::factory()->create(['role' => 'host']);
        $guest = User::factory()->create(['role' => 'guest']);

        $this->actingAs($host)
            ->delete(route('host.users.destroy', $guest))
            ->assertSessionHas('success');

        $this->assertDatabaseMissing('users', ['id' => $guest->id]);
    }

    public function test_host_role_cannot_be_demoted(): void
    {
        $host = User::factory()->create(['role' => 'host']);
        $otherHost = User::factory()->create(['role' => 'host']);

        $this->actingAs($host)
            ->put(route('host.users.update', $otherHost), [
                'full_name' => $otherHost->full_name,
                'role' => 'guest',
            ])
            ->assertSessionHasErrors('role');

        $this->assertSame('host', $otherHost->fresh()->role);
    }

    public function test_host_can_edit_user_without_role_field(): void
    {
        $host = User::factory()->create(['role' => 'host']);
        $guest = User::factory()->create(['role' => 'guest']);

        $this->actingAs($host)
            ->put(route('host.users.update', $guest), [
                'full_name' => 'Tên mới',
                'phone' => '0911222333',
            ])
            ->assertRedirect(route('host.users.index'));

        $this->assertSame('Tên mới', $guest->fresh()->full_name);
        $this->assertSame('guest', $guest->fresh()->role);
    }

    public function test_user_list_hides_delete_button_for_users_with_bookings(): void
    {
        $host = User::factory()->create(['role' => 'host']);
        $booking = Booking::factory()->create();
        $freeGuest = User::factory()->create(['role' => 'guest']);

        $this->actingAs($host)
            ->get(route('host.users.index'))
            ->assertOk()
            ->assertSee('action="'.route('host.users.destroy', $freeGuest).'"', false)
            ->assertDontSee('action="'.route('host.users.destroy', $booking->user_id).'"', false)
            ->assertDontSee('action="'.route('host.users.destroy', $host).'"', false);
    }
}

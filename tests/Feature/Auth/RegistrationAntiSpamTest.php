<?php

namespace Tests\Feature\Auth;

use App\Models\Booking;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class RegistrationAntiSpamTest extends TestCase
{
    use RefreshDatabase;

    private function validData(string $email, array $overrides = []): array
    {
        return array_merge([
            'full_name' => 'Khách Thử',
            'email' => $email,
            'phone' => '0901234567',
            'password' => 'matkhau123',
            'password_confirmation' => 'matkhau123',
        ], $overrides);
    }

    public function test_one_ip_can_create_at_most_three_accounts_in_ten_minutes(): void
    {
        Notification::fake();

        for ($i = 1; $i <= 3; $i++) {
            $this->post(route('register'), $this->validData("khach{$i}@example.com"))
                ->assertSessionHasNoErrors();
            $this->post(route('logout'));
        }

        $this->from(route('register'))
            ->post(route('register'), $this->validData('khach4@example.com'))
            ->assertRedirect(route('register'))
            ->assertSessionHasErrors(['register' => 'Bạn đã tạo quá nhiều tài khoản. Vui lòng thử lại sau 10 phút.']);

        $this->assertSame(3, User::count());

        $this->travel(11)->minutes();

        $this->post(route('register'), $this->validData('khach4@example.com'))
            ->assertSessionHasNoErrors();
        $this->assertSame(4, User::count());
    }

    public function test_typing_mistakes_do_not_count_toward_the_account_limit(): void
    {
        Notification::fake();

        for ($i = 0; $i < 5; $i++) {
            $this->post(route('register'), $this->validData('khach@example.com', ['password_confirmation' => 'sai12345']));
        }

        $this->post(route('register'), $this->validData('khach@example.com'))
            ->assertSessionHasNoErrors();
        $this->assertDatabaseHas('users', ['email' => 'khach@example.com']);
    }

    public function test_flooding_the_register_form_returns_429(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->post(route('register'), []);
        }

        $this->post(route('register'), [])->assertStatus(429);
    }

    public function test_register_form_contains_hidden_honeypot_field(): void
    {
        $this->get(route('register'))
            ->assertOk()
            ->assertSee('name="website"', false)
            ->assertSee('tabindex="-1"', false);
    }

    public function test_bot_filling_honeypot_creates_no_account_and_sends_no_mail(): void
    {
        Notification::fake();

        $this->from(route('register'))
            ->post(route('register'), $this->validData('bot@example.com', ['website' => 'http://spam.example']))
            ->assertRedirect(route('register'))
            ->assertSessionHasErrors('register');

        $this->assertDatabaseMissing('users', ['email' => 'bot@example.com']);
        $this->assertGuest();
        Notification::assertNothingSent();
    }

    public function test_empty_honeypot_does_not_block_real_users(): void
    {
        Notification::fake();

        $this->post(route('register'), $this->validData('nguoi-that@example.com', ['website' => '']))
            ->assertRedirect(route('verification.notice'));

        $this->assertDatabaseHas('users', ['email' => 'nguoi-that@example.com']);
    }

    public function test_prune_deletes_only_old_unverified_guest_accounts(): void
    {
        $oldUnverified = User::factory()->unverified()->create(['created_at' => now()->subHours(25)]);
        $newUnverified = User::factory()->unverified()->create(['created_at' => now()->subHours(23)]);
        $oldVerified = User::factory()->create(['created_at' => now()->subDays(10)]);
        $oldUnverifiedHost = User::factory()->unverified()->create([
            'role' => 'host',
            'created_at' => now()->subDays(10),
        ]);
        $oldUnverifiedWithBooking = User::factory()->unverified()->create(['created_at' => now()->subDays(10)]);
        Booking::factory()->create(['user_id' => $oldUnverifiedWithBooking->id]);

        $this->artisan('model:prune', ['--model' => [User::class]])->assertSuccessful();

        $this->assertModelMissing($oldUnverified);
        $this->assertModelExists($newUnverified);
        $this->assertModelExists($oldVerified);
        $this->assertModelExists($oldUnverifiedHost);
        $this->assertModelExists($oldUnverifiedWithBooking);
    }

    public function test_email_of_pruned_account_can_be_registered_again(): void
    {
        Notification::fake();
        User::factory()->unverified()->create([
            'email' => 'bi-chiem@example.com',
            'created_at' => now()->subHours(25),
        ]);

        $this->post(route('register'), $this->validData('bi-chiem@example.com'))
            ->assertSessionHasErrors('email');

        $this->artisan('model:prune', ['--model' => [User::class]]);

        $this->post(route('register'), $this->validData('bi-chiem@example.com'))
            ->assertSessionHasNoErrors();
        $this->assertSame(1, User::where('email', 'bi-chiem@example.com')->count());
    }

    public function test_prune_is_scheduled_hourly(): void
    {
        $this->artisan('schedule:list')
            ->expectsOutputToContain('model:prune')
            ->assertSuccessful();
    }
}

<?php

namespace Tests\Feature\Profile;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_profile_update_returns_vietnamese_validation_errors_for_invalid_input(): void
    {
        $user = User::factory()->create([
            'role' => 'guest',
            'full_name' => 'Nguyễn Văn A',
            'phone' => '0901234567',
        ]);

        $this->actingAs($user)
            ->from(route('profile.edit'))
            ->post(route('profile.update'), [
                'full_name' => 'A',
                'phone' => 'abc',
                'birthday' => now()->addDay()->format('Y-m-d'),
            ])
            ->assertSessionHasErrors([
                'full_name',
                'phone',
                'birthday',
            ])
            ->assertSessionHasErrors([
                'full_name' => 'Họ và tên phải có ít nhất 2 ký tự.',
                'phone' => 'Số điện thoại không hợp lệ. Ví dụ: 0901234567 hoặc +84901234567.',
                'birthday' => 'Ngày sinh không được lớn hơn ngày hiện tại.',
            ]);
    }

    public function test_host_can_open_profile_page(): void
    {
        $host = User::factory()->create(['role' => 'host']);

        $this->actingAs($host)
            ->get(route('profile.edit'))
            ->assertOk()
            ->assertViewIs('host.profile.edit')
            ->assertSee($host->email);
    }

    public function test_guest_still_gets_guest_profile_page(): void
    {
        $guest = User::factory()->create(['role' => 'guest']);

        $this->actingAs($guest)
            ->get(route('profile.edit'))
            ->assertOk()
            ->assertViewIs('guest.profile.edit');
    }

    public function test_host_can_update_profile(): void
    {
        $host = User::factory()->create(['role' => 'host']);

        $this->actingAs($host)
            ->post(route('profile.update'), [
                'full_name' => 'Chủ Khách Sạn',
                'phone' => '0901234567',
            ])
            ->assertSessionHas('success');

        $this->assertSame('Chủ Khách Sạn', $host->fresh()->full_name);
        $this->assertSame('0901234567', $host->fresh()->phone);
    }

    public function test_host_password_change_requires_correct_current_password(): void
    {
        $host = User::factory()->create(['role' => 'host']);

        $this->actingAs($host)
            ->post(route('profile.change-password'), [
                'current_password' => 'sai-mat-khau',
                'new_password' => 'matkhau123',
                'new_password_confirmation' => 'matkhau123',
            ])
            ->assertSessionHasErrors('current_password');
    }
}

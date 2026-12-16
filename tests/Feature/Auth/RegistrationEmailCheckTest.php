<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class RegistrationEmailCheckTest extends TestCase
{
    use RefreshDatabase;

    private function register(string $email)
    {
        return $this->from(route('register'))->post(route('register'), [
            'full_name' => 'Khách Thử',
            'email' => $email,
            'phone' => '0901234567',
            'password' => 'matkhau123',
            'password_confirmation' => 'matkhau123',
        ]);
    }

    public function test_disposable_email_is_rejected(): void
    {
        foreach (['abc@yopmail.com', 'ABC@Mailinator.com', 'abc@mail.yopmail.com', 'abc@10minutemail.com'] as $email) {
            $this->register($email)
                ->assertRedirect(route('register'))
                ->assertSessionHasErrors([
                    'email' => 'Hệ thống không nhận email dùng một lần (email tạm). Vui lòng dùng email bạn dùng thường xuyên.',
                ]);
        }

        $this->assertSame(0, User::count());
    }

    public function test_domain_that_only_looks_similar_is_not_treated_as_disposable(): void
    {
        Notification::fake();

        $this->register('abc@notyopmail.com')->assertSessionHasNoErrors();
    }

    public function test_domain_that_cannot_receive_mail_is_rejected_when_dns_check_is_on(): void
    {
        config(['hotel.check_email_dns' => true]);

        $this->register('abc@khong-ton-tai.invalid')
            ->assertRedirect(route('register'))
            ->assertSessionHasErrors([
                'email' => 'Tên miền email không tồn tại hoặc không nhận thư. Vui lòng kiểm tra lại phần sau dấu @.',
            ]);

        $this->assertSame(0, User::count());
    }

    public function test_dns_check_can_be_turned_off_for_offline_demo(): void
    {
        Notification::fake();
        config(['hotel.check_email_dns' => false]);

        $this->register('abc@khong-ton-tai.invalid')->assertSessionHasNoErrors();
        $this->assertDatabaseHas('users', ['email' => 'abc@khong-ton-tai.invalid']);
    }

    public function test_wrong_format_only_shows_format_error(): void
    {
        config(['hotel.check_email_dns' => true]);

        $this->register('abc@')->assertSessionHasErrors(['email' => 'Email không đúng định dạng.']);
        $this->assertCount(1, session('errors')->get('email'));
    }
}

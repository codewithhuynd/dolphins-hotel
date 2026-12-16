<?php

namespace Tests\Feature\Auth;

use App\Models\Room;
use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\Mailer\Exception\TransportException;
use Tests\TestCase;

class RegistrationUseCaseTest extends TestCase
{
    use RefreshDatabase;

    private function validData(array $overrides = []): array
    {
        return array_merge([
            'full_name' => 'Nguyễn Văn A',
            'email' => 'khach-moi@example.com',
            'phone' => '0901234567',
            'password' => 'matkhau123',
            'password_confirmation' => 'matkhau123',
        ], $overrides);
    }

    public function test_register_page_shows_all_required_fields(): void
    {
        $this->get(route('register'))
            ->assertOk()
            ->assertSee('name="full_name"', false)
            ->assertSee('name="email"', false)
            ->assertSee('name="phone"', false)
            ->assertSee('name="password"', false)
            ->assertSee('name="password_confirmation"', false);
    }

    public function test_main_flow_creates_account_hashes_password_sends_verification_and_shows_success(): void
    {
        Notification::fake();

        $this->post(route('register'), $this->validData())
            ->assertRedirect(route('verification.notice'))
            ->assertSessionHas('success');

        $user = User::where('email', 'khach-moi@example.com')->firstOrFail();

        $this->assertSame('Nguyễn Văn A', $user->full_name);
        $this->assertSame('0901234567', $user->phone);
        $this->assertSame('guest', $user->role);
        $this->assertNotSame('matkhau123', $user->password);
        $this->assertTrue(Hash::check('matkhau123', $user->password));
        $this->assertNull($user->email_verified_at);
        Notification::assertSentTo($user, VerifyEmail::class);

        $this->get(route('verification.notice'))
            ->assertOk()
            ->assertSee('Đăng ký thành công')
            ->assertSee(route('verification.send'), false);
    }

    public function test_phone_with_spaces_or_plus84_is_accepted(): void
    {
        Notification::fake();

        $this->post(route('register'), $this->validData(['phone' => '0901 234 567']))
            ->assertSessionHasNoErrors();
        $this->assertDatabaseHas('users', ['email' => 'khach-moi@example.com', 'phone' => '0901234567']);

        $this->post(route('logout'));

        $this->post(route('register'), $this->validData(['email' => 'khach-2@example.com', 'phone' => '+84901234567']))
            ->assertSessionHasNoErrors();
        $this->assertDatabaseHas('users', ['email' => 'khach-2@example.com', 'phone' => '+84901234567']);
    }

    public function test_a1_missing_fields_are_rejected(): void
    {
        $this->from(route('register'))
            ->post(route('register'), [])
            ->assertRedirect(route('register'))
            ->assertSessionHasErrors(['full_name', 'email', 'phone', 'password']);

        $this->assertSame(0, User::count());
        $this->assertGuest();
    }

    public function test_a1_invalid_email_and_phone_are_rejected_and_input_is_kept(): void
    {
        $this->from(route('register'))
            ->post(route('register'), $this->validData(['email' => 'khong-phai-email', 'phone' => '12345']))
            ->assertRedirect(route('register'))
            ->assertSessionHasErrors([
                'email' => 'Email không đúng định dạng.',
                'phone' => 'Số điện thoại không đúng định dạng. Ví dụ: 0901234567 hoặc +84901234567.',
            ])
            ->assertSessionHasInput('full_name', 'Nguyễn Văn A');

        $this->assertSame(0, User::count());
    }

    public function test_a2_duplicate_email_is_rejected_even_with_different_case_or_spaces(): void
    {
        User::factory()->create(['email' => 'khach-moi@example.com']);

        foreach (['khach-moi@example.com', '  KHACH-Moi@Example.com '] as $email) {
            $this->from(route('register'))
                ->post(route('register'), $this->validData(['email' => $email]))
                ->assertRedirect(route('register'))
                ->assertSessionHasErrors(['email' => 'Email này đã được đăng ký.']);
        }

        $this->assertSame(1, User::count());
        $this->assertGuest();
    }

    public function test_qd01_email_is_saved_in_lowercase(): void
    {
        Notification::fake();

        $this->post(route('register'), $this->validData(['email' => ' Khach-Moi@Example.COM ']));

        $this->assertDatabaseHas('users', ['email' => 'khach-moi@example.com']);
    }

    public function test_a3_password_confirmation_mismatch_is_rejected(): void
    {
        $this->from(route('register'))
            ->post(route('register'), $this->validData(['password_confirmation' => 'khac12345']))
            ->assertRedirect(route('register'))
            ->assertSessionHasErrors(['password' => 'Xác nhận mật khẩu không khớp.']);

        $this->assertSame(0, User::count());
    }

    public function test_qd02_weak_passwords_are_rejected(): void
    {
        $weakPasswords = [
            'abc123' => 'Mật khẩu phải có ít nhất 8 ký tự.',
            'chiconchu' => 'Mật khẩu phải chứa ít nhất 1 chữ cái và 1 số.',
            '12345678' => 'Mật khẩu phải chứa ít nhất 1 chữ cái và 1 số.',
        ];

        foreach ($weakPasswords as $password => $message) {
            $this->from(route('register'))
                ->post(route('register'), $this->validData([
                    'password' => $password,
                    'password_confirmation' => $password,
                ]))
                ->assertSessionHasErrors(['password' => $message]);
        }

        $this->assertSame(0, User::count());
    }

    public function test_a4_mail_failure_keeps_account_and_allows_resend(): void
    {
        Notification::shouldReceive('send')->once()->andThrow(new TransportException('SMTP connection refused'));

        $this->post(route('register'), $this->validData())
            ->assertRedirect(route('verification.notice'))
            ->assertSessionHas('error', 'Tài khoản đã được tạo nhưng chưa gửi được email xác minh. Vui lòng kiểm tra SMTP và gửi lại.');

        $user = User::where('email', 'khach-moi@example.com')->firstOrFail();
        $this->assertAuthenticatedAs($user);

        $this->get(route('verification.notice'))
            ->assertOk()
            ->assertSee(route('verification.send'), false);
    }

    public function test_a5_database_error_shows_failure_and_creates_no_account(): void
    {
        Notification::fake();
        User::creating(fn () => throw new \RuntimeException('Mất kết nối CSDL'));

        $this->from(route('register'))
            ->post(route('register'), $this->validData())
            ->assertRedirect(route('register'))
            ->assertSessionHasErrors(['register' => 'Đăng ký thất bại, vui lòng thử lại sau.'])
            ->assertSessionHasInput('email', 'khach-moi@example.com')
            ->assertSessionMissing('_old_input.password');

        $this->assertSame(0, User::count());
        $this->assertGuest();
        Notification::assertNothingSent();
    }

    public function test_a5_database_down_during_validation_shows_failure_instead_of_500(): void
    {
        Schema::drop('users');

        $this->from(route('register'))
            ->post(route('register'), $this->validData())
            ->assertRedirect(route('register'))
            ->assertSessionHasErrors(['system' => 'Đăng ký thất bại, vui lòng thử lại sau.'])
            ->assertSessionHasInput('email', 'khach-moi@example.com');

        $this->assertGuest();
    }

    public function test_a5_race_on_same_email_is_reported_as_duplicate(): void
    {
        User::creating(fn () => throw new UniqueConstraintViolationException(
            'sqlite', 'insert into users', [], new \Exception('UNIQUE constraint failed: users.email')
        ));

        $this->from(route('register'))
            ->post(route('register'), $this->validData())
            ->assertRedirect(route('register'))
            ->assertSessionHasErrors(['email' => 'Email này đã được đăng ký.']);

        $this->assertGuest();
    }

    public function test_qd03_unverified_user_cannot_book_until_email_is_verified(): void
    {
        Notification::fake();
        $room = Room::factory()->create();

        $this->post(route('register'), $this->validData());
        $user = User::where('email', 'khach-moi@example.com')->firstOrFail();

        $this->get(route('guest.bookings.create', $room))
            ->assertRedirect(route('verification.notice'));
        $this->get(route('guest.bookings.index'))
            ->assertRedirect(route('verification.notice'));

        $user->markEmailAsVerified();

        $this->actingAs($user->fresh())
            ->get(route('guest.bookings.index'))
            ->assertOk();
    }

    public function test_logged_in_user_cannot_open_register_page(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('register'))
            ->assertRedirect(route('home'));
    }
}

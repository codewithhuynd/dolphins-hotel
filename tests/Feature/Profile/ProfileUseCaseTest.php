<?php

namespace Tests\Feature\Profile;

use App\Mail\EmailChangeConfirmationMail;
use App\Mail\PasswordChangeConfirmationMail;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class ProfileUseCaseTest extends TestCase
{
    use RefreshDatabase;

    private User $guest;

    protected function setUp(): void
    {
        parent::setUp();

        $this->guest = User::factory()->create([
            'full_name' => 'Nguyễn Văn A',
            'email' => 'khach@example.com',
            'phone' => '0901234567',
            'password' => Hash::make('matkhau123'),
        ]);
    }

    private function update(array $overrides = [])
    {
        return $this->actingAs($this->guest)
            ->from(route('profile.edit'))
            ->post(route('profile.update'), array_merge([
                'full_name' => 'Nguyễn Văn A',
                'email' => 'khach@example.com',
                'phone' => '0901234567',
            ], $overrides));
    }

    private function sentConfirmUrl(): string
    {
        $url = null;
        Mail::assertSent(EmailChangeConfirmationMail::class, function (EmailChangeConfirmationMail $mail) use (&$url) {
            $url = $mail->confirmUrl;

            return true;
        });

        return $url;
    }

    public function test_a1_guest_not_logged_in_is_sent_to_login(): void
    {
        $this->get(route('profile.edit'))->assertRedirect(route('login'));
        $this->post(route('profile.update'), ['full_name' => 'X'])->assertRedirect(route('login'));
    }

    public function test_step_3_profile_page_shows_current_information(): void
    {
        $this->actingAs($this->guest)
            ->get(route('profile.edit'))
            ->assertOk()
            ->assertSee('value="Nguyễn Văn A"', false)
            ->assertSee('value="khach@example.com"', false)
            ->assertSee('value="0901234567"', false);
    }

    public function test_steps_6_to_10_update_name_and_phone_successfully(): void
    {
        $this->update(['full_name' => '  Trần Thị B ', 'phone' => '0912 345 678'])
            ->assertRedirect(route('profile.edit'))
            ->assertSessionHas('success', 'Cập nhật thông tin cá nhân thành công.');

        $this->guest->refresh();
        $this->assertSame('Trần Thị B', $this->guest->full_name);
        $this->assertSame('0912345678', $this->guest->phone);

        $this->get(route('profile.edit'))->assertSee('value="Trần Thị B"', false);
    }

    public function test_a2_qd03_empty_name_is_rejected(): void
    {
        $this->update(['full_name' => '   '])
            ->assertSessionHasErrors(['full_name' => 'Họ và tên không được để trống.']);

        $this->assertSame('Nguyễn Văn A', $this->guest->fresh()->full_name);
    }

    public function test_a3_invalid_email_is_rejected(): void
    {
        $this->update(['email' => 'khong-phai-email'])
            ->assertSessionHasErrors(['email' => 'Email không hợp lệ.']);

        $this->assertSame('khach@example.com', $this->guest->fresh()->email);
    }

    public function test_a4_qd01_email_of_another_account_is_rejected(): void
    {
        User::factory()->create(['email' => 'nguoi-khac@example.com']);

        $this->update(['email' => 'Nguoi-Khac@Example.com'])
            ->assertSessionHasErrors(['email' => 'Email này đã được tài khoản khác sử dụng. Vui lòng nhập email khác.']);

        $this->assertNull($this->guest->fresh()->pending_email);
    }

    public function test_keeping_own_email_is_not_treated_as_duplicate(): void
    {
        $this->update()->assertSessionHasNoErrors();
    }

    public function test_a5_invalid_or_missing_phone_is_rejected(): void
    {
        $this->update(['phone' => '12345'])
            ->assertSessionHasErrors(['phone' => 'Số điện thoại không hợp lệ. Ví dụ: 0901234567 hoặc +84901234567.']);

        $this->update(['phone' => ''])
            ->assertSessionHasErrors(['phone' => 'Vui lòng nhập số điện thoại.']);

        $this->assertSame('0901234567', $this->guest->fresh()->phone);
    }

    public function test_a6_database_error_shows_failure_and_keeps_old_data(): void
    {
        User::updating(fn () => throw new \RuntimeException('Mất kết nối CSDL'));

        $this->update(['full_name' => 'Tên Mới'])
            ->assertRedirect(route('profile.edit'))
            ->assertSessionHas('error', 'Cập nhật thất bại do lỗi hệ thống. Thông tin cũ của bạn được giữ nguyên, vui lòng thử lại sau.')
            ->assertSessionHasInput('full_name', 'Tên Mới');

        User::flushEventListeners();
        $this->assertSame('Nguyễn Văn A', $this->guest->fresh()->full_name);
    }

    public function test_changing_email_requires_confirmation_from_new_address(): void
    {
        Mail::fake();

        $this->update(['email' => 'Moi@Example.com'])
            ->assertSessionHas('success');

        $this->guest->refresh();
        $this->assertSame('khach@example.com', $this->guest->email);
        $this->assertSame('moi@example.com', $this->guest->pending_email);
        Mail::assertSent(EmailChangeConfirmationMail::class, fn ($mail) => $mail->hasTo('moi@example.com'));

        $this->get(route('profile.edit'))->assertSee('Đang chờ xác nhận email mới');

        $this->get($this->sentConfirmUrl())
            ->assertRedirect(route('profile.edit'))
            ->assertSessionHas('success');

        $this->guest->refresh();
        $this->assertSame('moi@example.com', $this->guest->email);
        $this->assertNull($this->guest->pending_email);
        $this->assertNotNull($this->guest->email_verified_at);

        $this->post(route('logout'));
        $this->post(route('login'), ['email' => 'khach@example.com', 'password' => 'matkhau123'])->assertSessionHasErrors('email');
        $this->post(route('login'), ['email' => 'moi@example.com', 'password' => 'matkhau123'])->assertRedirect(route('home'));
    }

    public function test_tampered_or_expired_confirmation_link_is_rejected(): void
    {
        Mail::fake();
        $this->update(['email' => 'moi@example.com']);
        $url = $this->sentConfirmUrl();

        $this->get(str_replace('moi%40example.com', 'hacker%40example.com', $url))->assertForbidden();

        $this->travel(61)->minutes();
        $this->get($url)->assertForbidden();

        $this->assertSame('khach@example.com', $this->guest->fresh()->email);
    }

    public function test_old_link_stops_working_after_requesting_another_email_or_cancelling(): void
    {
        Mail::fake();
        $this->update(['email' => 'moi1@example.com']);
        $firstUrl = $this->sentConfirmUrl();

        Mail::fake();
        $this->update(['email' => 'moi2@example.com']);

        $this->get($firstUrl)->assertSessionHas('error', 'Link xác nhận đổi email không còn hiệu lực.');

        $this->post(route('profile.email.cancel'))->assertSessionHas('success');
        $this->assertNull($this->guest->fresh()->pending_email);
        $this->get($this->sentConfirmUrl())->assertSessionHas('error');

        $this->assertSame('khach@example.com', $this->guest->fresh()->email);
    }

    public function test_email_taken_while_waiting_for_confirmation_is_not_applied(): void
    {
        Mail::fake();
        $this->update(['email' => 'moi@example.com']);
        $url = $this->sentConfirmUrl();

        User::factory()->create(['email' => 'moi@example.com']);

        $this->get($url)->assertSessionHas('error');
        $this->assertSame('khach@example.com', $this->guest->fresh()->email);
    }

    public function test_disposable_new_email_is_rejected(): void
    {
        $this->update(['email' => 'abc@yopmail.com'])->assertSessionHasErrors('email');
        $this->assertNull($this->guest->fresh()->pending_email);
    }

    public function test_qd02_qd05_cannot_change_role_or_another_users_data(): void
    {
        $other = User::factory()->create(['full_name' => 'Người Khác']);

        $this->update([
            'role' => 'host',
            'id' => $other->id,
            'user_id' => $other->id,
            'locked_at' => null,
            'email_verified_at' => null,
        ])->assertSessionHasNoErrors();

        $this->assertSame('guest', $this->guest->fresh()->role);
        $this->assertNotNull($this->guest->fresh()->email_verified_at);
        $this->assertSame('Người Khác', $other->fresh()->full_name);
    }

    public function test_staff_email_cannot_be_changed_from_profile(): void
    {
        $receptionist = User::factory()->create(['role' => 'receptionist', 'email' => 'letan@example.com']);

        $this->actingAs($receptionist)
            ->post(route('profile.update'), ['full_name' => 'Lễ Tân', 'email' => 'khac@example.com'])
            ->assertSessionHasNoErrors();

        $this->assertSame('letan@example.com', $receptionist->fresh()->email);
        $this->assertNull($receptionist->fresh()->pending_email);
    }

    private function changePassword(array $data)
    {
        return $this->actingAs($this->guest)
            ->from(route('profile.edit'))
            ->post(route('profile.change-password'), $data);
    }

    public function test_b1_qd06_wrong_current_password_is_rejected(): void
    {
        $this->changePassword([
            'current_password' => 'sai-mat-khau1',
            'new_password' => 'matkhaumoi456',
            'new_password_confirmation' => 'matkhaumoi456',
        ])->assertSessionHasErrors(['current_password' => 'Mật khẩu hiện tại không đúng.']);

        $this->assertTrue(Hash::check('matkhau123', $this->guest->fresh()->password));
    }

    public function test_b2_qd07_weak_new_password_is_rejected(): void
    {
        $this->changePassword([
            'current_password' => 'matkhau123',
            'new_password' => '12345678',
            'new_password_confirmation' => '12345678',
        ])->assertSessionHasErrors(['new_password' => 'Mật khẩu mới phải chứa ít nhất 1 chữ cái và 1 số.']);
    }

    public function test_b3_confirmation_mismatch_is_rejected(): void
    {
        $this->changePassword([
            'current_password' => 'matkhau123',
            'new_password' => 'matkhaumoi456',
            'new_password_confirmation' => 'matkhaukhac789',
        ])->assertSessionHasErrors(['new_password' => 'Xác nhận mật khẩu không khớp.']);
    }

    public function test_b4_failure_keeps_current_password(): void
    {
        Mail::shouldReceive('to')->andThrow(new \RuntimeException('SMTP lỗi'));

        $this->changePassword([
            'current_password' => 'matkhau123',
            'new_password' => 'matkhaumoi456',
            'new_password_confirmation' => 'matkhaumoi456',
        ])->assertSessionHas('error');

        $this->assertTrue(Hash::check('matkhau123', $this->guest->fresh()->password));
    }

    public function test_steps_7_8_valid_change_is_hashed_and_applied_after_email_confirmation(): void
    {
        Mail::fake();

        $this->changePassword([
            'current_password' => 'matkhau123',
            'new_password' => 'matkhaumoi456',
            'new_password_confirmation' => 'matkhaumoi456',
        ])->assertSessionHas('success');

        $token = null;
        Mail::assertSent(PasswordChangeConfirmationMail::class, function ($mail) use (&$token) {
            $token = $mail->token;

            return true;
        });

        $this->get(route('profile.change-password.confirm', ['token' => $token]));

        $password = $this->guest->fresh()->password;
        $this->assertNotSame('matkhaumoi456', $password);
        $this->assertTrue(Hash::check('matkhaumoi456', $password));
    }
}

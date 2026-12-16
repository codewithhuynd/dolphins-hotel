<?php

namespace Tests\Feature\Host;

use App\Mail\StaffInvitationMail;
use App\Models\Booking;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class StaffAccountTest extends TestCase
{
    use RefreshDatabase;

    private User $host;

    protected function setUp(): void
    {
        parent::setUp();

        $this->host = User::factory()->create(['role' => 'host', 'email' => 'chu@example.com']);
    }

    private function inviteReceptionist(string $email = 'letan-moi@example.com'): array
    {
        Mail::fake();

        $this->actingAs($this->host)->post(route('host.register-host.store'), [
            'full_name' => 'Lễ Tân Mới',
            'email' => $email,
            'role' => 'receptionist',
        ]);

        $token = null;
        Mail::assertSent(StaffInvitationMail::class, function (StaffInvitationMail $mail) use (&$token) {
            $token = $mail->token;

            return true;
        });

        $this->post(route('logout'));

        return [User::where('email', $email)->firstOrFail(), $token];
    }

    private function acceptInvitation(string $email, string $token, string $password = 'matkhau123')
    {
        return $this->from(route('staff-invitation.show', ['token' => $token, 'email' => $email]))
            ->post(route('staff-invitation.accept'), [
                'token' => $token,
                'email' => $email,
                'password' => $password,
                'password_confirmation' => $password,
            ]);
    }

    public function test_invite_form_has_no_password_fields(): void
    {
        $this->actingAs($this->host)
            ->get(route('host.register-host.create'))
            ->assertOk()
            ->assertDontSee('name="password"', false)
            ->assertSee('Gửi lời mời');
    }

    public function test_host_invites_receptionist_and_mail_contains_activation_link(): void
    {
        Mail::fake();

        $this->actingAs($this->host)
            ->post(route('host.register-host.store'), [
                'full_name' => 'Lễ Tân Mới',
                'email' => '  LeTan-Moi@Example.com ',
                'role' => 'receptionist',
            ])
            ->assertRedirect(route('host.users.index'))
            ->assertSessionHas('success');

        $staff = User::where('email', 'letan-moi@example.com')->firstOrFail();
        $this->assertTrue($staff->isPendingInvitation());

        Mail::assertSent(StaffInvitationMail::class, function (StaffInvitationMail $mail) use ($staff) {
            $html = $mail->render();

            return $mail->hasTo($staff->email)
                && str_contains($html, route('staff-invitation.show', ['token' => $mail->token, 'email' => $staff->email]))
                && str_contains($html, 'lễ tân');
        });

        $this->get(route('host.users.index'))
            ->assertSee('Chờ kích hoạt')
            ->assertSee(route('host.users.resend-invitation', $staff), false);
    }

    public function test_invited_staff_cannot_log_in_before_setting_password(): void
    {
        [$staff] = $this->inviteReceptionist();

        $this->post(route('login'), ['email' => $staff->email, 'password' => 'abc12345'])
            ->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_staff_sets_own_password_via_link_then_logs_in(): void
    {
        [$staff, $token] = $this->inviteReceptionist();

        $this->get(route('staff-invitation.show', ['token' => $token, 'email' => $staff->email]))
            ->assertOk()
            ->assertSee('Kích hoạt tài khoản')
            ->assertSee($staff->email);

        $this->acceptInvitation($staff->email, $token)
            ->assertRedirect(route('login'))
            ->assertSessionHas('status');

        $staff->refresh();
        $this->assertTrue(Hash::check('matkhau123', $staff->password));
        $this->assertNotNull($staff->email_verified_at);

        $this->post(route('login'), ['email' => $staff->email, 'password' => 'matkhau123'])
            ->assertRedirect(route('host.bookings.index'));
    }

    public function test_invitation_link_works_only_once(): void
    {
        [$staff, $token] = $this->inviteReceptionist();

        $this->acceptInvitation($staff->email, $token)->assertRedirect(route('login'));

        $this->acceptInvitation($staff->email, $token, 'matkhaukhac999')
            ->assertSessionHasErrors('email');
        $this->assertTrue(Hash::check('matkhau123', $staff->fresh()->password));
    }

    public function test_invitation_link_expires_after_72_hours(): void
    {
        [$staff, $token] = $this->inviteReceptionist();

        $this->travel(73)->hours();

        $this->acceptInvitation($staff->email, $token)
            ->assertSessionHasErrors(['email' => 'Link mời không hợp lệ hoặc đã hết hạn. Vui lòng liên hệ chủ khách sạn để được gửi lại.']);
        $this->assertTrue($staff->fresh()->isPendingInvitation());
    }

    public function test_wrong_token_or_weak_password_is_rejected(): void
    {
        [$staff, $token] = $this->inviteReceptionist();

        $this->acceptInvitation($staff->email, 'token-sai')->assertSessionHasErrors('email');
        $this->acceptInvitation($staff->email, $token, '12345678')
            ->assertSessionHasErrors(['password' => 'Mật khẩu phải chứa ít nhất 1 chữ cái và 1 số.']);

        $this->assertTrue($staff->fresh()->isPendingInvitation());
    }

    public function test_guest_account_cannot_use_invitation_page_to_reset_password(): void
    {
        $guest = User::factory()->create(['email' => 'khach@example.com']);
        $token = app('auth.password')->broker('staff_invitations')->createToken($guest);

        $this->acceptInvitation($guest->email, $token)->assertSessionHasErrors('email');
    }

    public function test_resend_invitation_issues_new_link_and_old_link_stops_working(): void
    {
        [$staff, $oldToken] = $this->inviteReceptionist();

        $this->travel(2)->minutes();

        Mail::fake();
        $this->actingAs($this->host)
            ->post(route('host.users.resend-invitation', $staff))
            ->assertSessionHas('success');

        $newToken = null;
        Mail::assertSent(StaffInvitationMail::class, function ($mail) use (&$newToken) {
            $newToken = $mail->token;

            return true;
        });
        $this->post(route('logout'));

        $this->acceptInvitation($staff->email, $oldToken)->assertSessionHasErrors('email');
        $this->acceptInvitation($staff->email, $newToken)->assertRedirect(route('login'));
    }

    public function test_resend_is_throttled_and_not_allowed_for_active_accounts(): void
    {
        [$staff] = $this->inviteReceptionist();

        $this->actingAs($this->host)
            ->post(route('host.users.resend-invitation', $staff))
            ->assertSessionHasErrors();

        $active = User::factory()->create(['role' => 'receptionist']);
        $this->post(route('host.users.resend-invitation', $active))->assertSessionHasErrors();
    }

    public function test_invite_rejects_disposable_email(): void
    {
        $this->actingAs($this->host)
            ->post(route('host.register-host.store'), [
                'full_name' => 'Email Tạm',
                'email' => 'abc@yopmail.com',
                'role' => 'receptionist',
            ])
            ->assertSessionHasErrors('email');

        $this->assertDatabaseMissing('users', ['email' => 'abc@yopmail.com']);
    }

    public function test_host_locks_receptionist_who_then_cannot_log_in(): void
    {
        $staff = User::factory()->create(['role' => 'receptionist', 'password' => Hash::make('matkhau123')]);

        $this->actingAs($this->host)
            ->post(route('host.users.lock', $staff))
            ->assertSessionHas('success');
        $this->assertTrue($staff->fresh()->isLocked());

        $this->get(route('host.users.index'))->assertSee('Đã khoá')->assertSee('Mở khoá');
        $this->post(route('logout'));

        $this->post(route('login'), ['email' => $staff->email, 'password' => 'matkhau123'])
            ->assertSessionHasErrors(['email' => 'Tài khoản của bạn đã bị khoá. Vui lòng liên hệ khách sạn để được hỗ trợ.']);
        $this->assertGuest();
    }

    public function test_locked_user_who_is_logged_in_is_kicked_out_on_next_page(): void
    {
        $staff = User::factory()->create(['role' => 'receptionist', 'password' => Hash::make('matkhau123')]);

        $this->post(route('login'), ['email' => $staff->email, 'password' => 'matkhau123']);
        $this->get(route('host.bookings.index'))->assertOk();

        $staff->forceFill(['locked_at' => now()])->save();
        $this->app['auth']->forgetGuards();

        $this->get(route('host.bookings.index'))
            ->assertRedirect(route('login'))
            ->assertSessionHas('error');
        $this->assertGuest();
    }

    public function test_unlock_restores_access(): void
    {
        $staff = User::factory()->create([
            'role' => 'receptionist',
            'password' => Hash::make('matkhau123'),
        ]);
        $staff->forceFill(['locked_at' => now()])->save();

        $this->actingAs($this->host)->post(route('host.users.unlock', $staff))->assertSessionHas('success');
        $this->post(route('logout'));

        $this->post(route('login'), ['email' => $staff->email, 'password' => 'matkhau123'])
            ->assertRedirect(route('host.bookings.index'));
    }

    public function test_host_cannot_lock_self_or_another_host(): void
    {
        $otherHost = User::factory()->create(['role' => 'host']);

        $this->actingAs($this->host)->post(route('host.users.lock', $this->host))->assertSessionHasErrors();
        $this->post(route('host.users.lock', $otherHost))->assertSessionHasErrors();

        $this->assertFalse($this->host->fresh()->isLocked());
        $this->assertFalse($otherHost->fresh()->isLocked());
    }

    public function test_locked_guest_keeps_booking_history(): void
    {
        $guest = User::factory()->create();
        $booking = Booking::factory()->create(['user_id' => $guest->id]);

        $this->actingAs($this->host)->post(route('host.users.lock', $guest));

        $this->assertModelExists($guest);
        $this->assertModelExists($booking);
    }

    public function test_activated_staff_can_only_be_locked_not_deleted(): void
    {
        $staff = User::factory()->create(['role' => 'receptionist']);

        $this->actingAs($this->host)
            ->delete(route('host.users.destroy', $staff))
            ->assertSessionHasErrors();
        $this->assertModelExists($staff);

        $this->get(route('host.users.index'))
            ->assertDontSee('action="'.route('host.users.destroy', $staff).'"', false)
            ->assertSee(route('host.users.lock', $staff), false);
    }

    public function test_pending_invitation_can_be_deleted_to_cancel_it(): void
    {
        [$staff] = $this->inviteReceptionist();

        $this->actingAs($this->host)
            ->delete(route('host.users.destroy', $staff))
            ->assertSessionHas('success');

        $this->assertModelMissing($staff);
    }

    public function test_locked_staff_does_not_receive_new_booking_notifications(): void
    {
        $active = User::factory()->create(['role' => 'receptionist']);
        $locked = User::factory()->create(['role' => 'receptionist']);
        $locked->forceFill(['locked_at' => now()])->save();

        notifyRole(['host', 'receptionist'], 'Đơn mới', 'Có đơn đặt phòng mới');

        $this->assertSame(1, $active->notifications()->count());
        $this->assertSame(0, $locked->notifications()->count());
    }

    public function test_locked_invited_staff_cannot_activate(): void
    {
        [$staff, $token] = $this->inviteReceptionist();
        $staff->forceFill(['locked_at' => now()])->save();

        $this->acceptInvitation($staff->email, $token)->assertSessionHasErrors('email');
        $this->assertTrue($staff->fresh()->isPendingInvitation());
    }
}

<?php

namespace App\Mail;

use App\Models\User;
use App\Services\StaffInvitationService;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class StaffInvitationMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public User $user,
        public string $token,
    ) {}

    public function build(): self
    {
        $expireMinutes = (int) config('auth.passwords.'.StaffInvitationService::BROKER.'.expire');

        return $this->subject('Lời mời tham gia hệ thống quản lý khách sạn')
            ->view('emails.staff-invitation')
            ->with([
                'user' => $this->user,
                'roleLabel' => mb_strtolower($this->user->roleLabel()),
                'acceptUrl' => route('staff-invitation.show', ['token' => $this->token, 'email' => $this->user->email]),
                'expiresAt' => now()->addMinutes($expireMinutes)->timezone('Asia/Ho_Chi_Minh')->format('H:i d/m/Y'),
            ]);
    }
}

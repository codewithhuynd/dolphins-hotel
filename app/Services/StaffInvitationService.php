<?php

namespace App\Services;

use App\Mail\StaffInvitationMail;
use App\Models\User;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;

class StaffInvitationService
{
    public const BROKER = 'staff_invitations';

    public function recentlySent(User $user): bool
    {
        return Password::broker(self::BROKER)->getRepository()->recentlyCreatedToken($user);
    }

    public function send(User $user): bool
    {
        $token = Password::broker(self::BROKER)->createToken($user);

        try {
            Mail::to($user->email)->send(new StaffInvitationMail($user, $token));

            return true;
        } catch (\Throwable $exception) {
            Log::warning('Không gửi được email mời nhân viên.', [
                'user_id' => $user->id,
                'exception' => $exception,
            ]);

            return false;
        }
    }
}

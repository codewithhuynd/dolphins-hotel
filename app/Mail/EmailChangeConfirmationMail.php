<?php

namespace App\Mail;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class EmailChangeConfirmationMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public User $user,
        public string $confirmUrl,
        public int $expireMinutes,
    ) {}

    public function build(): self
    {
        return $this->subject('Xác nhận đổi email tài khoản')
            ->view('emails.email-change-confirmation');
    }
}

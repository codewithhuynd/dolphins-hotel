<?php

namespace Tests\Feature\Contact;

use App\Models\ContactMessage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mailer\Exception\TransportException;
use Tests\TestCase;

class ContactMessageTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_can_submit_contact_message_and_redirect_back_to_home_contact_section(): void
    {
        $user = User::factory()->create([
            'role' => 'guest',
            'email_verified_at' => now(),
        ]);

        $this->actingAs($user)
            ->from(route('home'))
            ->post(route('contact-messages.store'), [
                'name' => 'Guest Bug',
                'email' => 'guest-bug@example.com',
                'message' => 'Test message from guest.',
            ])
            ->assertRedirect(route('home').'#contact')
            ->assertSessionHas('success', 'Tin nhắn đã được gửi thành công.');

        $this->assertDatabaseHas('contact_messages', [
            'email' => 'guest-bug@example.com',
            'message' => 'Test message from guest.',
            'status' => 'unread',
        ]);

        $this->assertDatabaseCount('contact_messages', 1);
    }

    public function test_contact_reply_mail_failure_keeps_message_unreplied(): void
    {
        $host = User::factory()->create(['role' => 'host']);
        $message = ContactMessage::create(['name' => 'Khách', 'email' => 'khach@example.com', 'message' => 'Xin chào', 'status' => 'read']);
        Mail::shouldReceive('to')->andThrow(new TransportException('SMTP down'));

        $this->actingAs($host)
            ->post(route('host.contact-messages.send-reply', $message), ['reply_message' => 'Cảm ơn bạn'])
            ->assertSessionHasErrors('reply_message');

        $this->assertSame('read', $message->fresh()->status);
    }

    public function test_contact_form_is_rate_limited_and_length_limited(): void
    {
        $this->post(route('contact-messages.store'), ['name' => 'A', 'email' => 'a@example.com', 'message' => str_repeat('a', 2001)])
            ->assertSessionHasErrors('message');

        for ($i = 0; $i < 2; $i++) {
            $this->post(route('contact-messages.store'), ['name' => 'A', 'email' => 'a@example.com', 'message' => 'Xin chào']);
        }

        $this->post(route('contact-messages.store'), ['name' => 'A', 'email' => 'a@example.com', 'message' => 'Xin chào'])
            ->assertStatus(429);
    }
}

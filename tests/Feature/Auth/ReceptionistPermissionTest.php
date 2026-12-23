<?php

namespace Tests\Feature\Auth;

use App\Models\Booking;
use App\Models\BookingCancellation;
use App\Models\ContactMessage;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\Review;
use App\Models\Room;
use App\Models\RoomTypeImage;
use App\Models\User;
use App\Notifications\SystemNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Tests\Concerns\InteractsWithVnpay;
use Tests\TestCase;

class ReceptionistPermissionTest extends TestCase
{
    use InteractsWithVnpay;
    use RefreshDatabase;

    private User $host;

    private User $receptionist;

    private User $guest;

    protected function setUp(): void
    {
        parent::setUp();

        $this->host = User::factory()->create(['role' => 'host']);
        $this->receptionist = User::factory()->create(['role' => 'receptionist']);
        $this->guest = User::factory()->create(['role' => 'guest']);
    }

    private function hostOnlyPages(): array
    {
        $room = Room::factory()->create();

        return [
            route('host.dashboard'),
            route('host.register-host.create'),
            route('host.rooms.create'),
            route('host.rooms.edit', $room),
            route('host.payment-methods.index'),
            route('host.payment-methods.create'),
            route('host.users.index'),
            route('host.users.show', $this->guest),
            route('host.reviews.index'),
            route('host.hotel-settings.index'),
            route('host.hotel-settings.edit'),
            route('host.about-sections.index'),
            route('host.services.index'),
        ];
    }

    private function receptionistPages(): array
    {
        $booking = Booking::factory()->create(['user_id' => $this->guest->id]);
        $payment = $this->createDepositPayment($booking, 'unpaid');
        $message = ContactMessage::create(['name' => 'Khách', 'email' => 'khach@example.com', 'message' => 'Xin chào', 'status' => 'unread']);

        return [
            route('host.bookings.index'),
            route('host.bookings.show', $booking),
            route('host.payments.index'),
            route('host.payments.show', $payment),
            route('host.rooms.index'),
            route('host.contact-messages.index'),
            route('host.contact-messages.show', $message),
            route('profile.edit'),
            route('notifications.index'),
        ];
    }

    private function createDepositPayment(Booking $booking, string $status): Payment
    {
        return Payment::create([
            'booking_id' => $booking->id,
            'transaction_code' => 'DEP-'.$booking->id,
            'amount' => 300000,
            'status' => $status,
            'deposit_deadline' => now()->addDay(),
        ]);
    }

    public function test_receptionist_gets_403_on_host_only_pages(): void
    {
        foreach ($this->hostOnlyPages() as $url) {
            $this->actingAs($this->receptionist)->get($url)->assertForbidden();
        }
    }

    public function test_receptionist_cannot_perform_host_only_actions(): void
    {
        $room = Room::factory()->create();
        $image = RoomTypeImage::create(['room_type_id' => $room->room_type_id, 'image_path' => 'room-types/a.jpg', 'is_main' => true]);
        $booking = Booking::factory()->create(['user_id' => $this->guest->id, 'status' => 'completed']);
        $review = Review::create(['booking_id' => $booking->id, 'user_id' => $this->guest->id, 'room_id' => $booking->room_id, 'rating' => 5]);
        $cancellation = BookingCancellation::create([
            'booking_id' => $booking->id,
            'cancelled_by_user_id' => $this->host->id,
            'cancelled_by_type' => 'host',
            'reason' => 'Thử',
            'refund_completed' => false,
            'cancelled_at' => now(),
        ]);
        $paymentMethod = PaymentMethod::create(['name' => 'VCB', 'type' => 'bank_transfer', 'is_active' => true]);
        $message = ContactMessage::create(['name' => 'Khách', 'email' => 'khach@example.com', 'message' => 'Xin chào', 'status' => 'unread']);

        $actions = [
            ['post', route('host.rooms.store'), ['room_code' => 'P1', 'room_type_id' => $room->room_type_id, 'floor' => 1, 'status' => 'available']],
            ['put', route('host.rooms.update', $room), ['note' => 'Đổi ghi chú']],
            ['delete', route('host.rooms.destroy', $room), []],
            ['post', route('host.room-types.store'), ['name' => 'X', 'price' => 1, 'capacity' => 1]],
            ['put', route('host.room-types.update', $room->room_type_id), ['name' => 'Đổi tên']],
            ['delete', route('host.room-types.destroy', $room->room_type_id), []],
            ['post', route('host.room-types.images.store', $room->room_type_id), []],
            ['post', route('host.room-type-images.main', $image), []],
            ['delete', route('host.room-type-images.destroy', $image), []],
            ['post', route('host.refunds.approve', $booking), []],
            ['post', route('host.reviews.toggle', $review), []],
            ['delete', route('host.users.destroy', $this->guest), []],
            ['post', route('host.register-host.store'), ['full_name' => 'X', 'email' => 'x@example.com', 'password' => 'abc12345', 'password_confirmation' => 'abc12345']],
            ['delete', route('host.payment-methods.destroy', $paymentMethod), []],
            ['delete', route('host.contact-messages.destroy', $message), []],
            ['put', route('host.hotel-settings.update'), ['deposit_percent' => 50]],
        ];

        foreach ($actions as [$httpVerb, $url, $data]) {
            $this->actingAs($this->receptionist)->{$httpVerb}($url, $data)->assertForbidden();
        }

        $this->assertNotNull($room->fresh());
        $this->assertNotNull($image->fresh());
        $this->assertFalse($review->fresh()->is_hidden);
        $this->assertFalse($cancellation->fresh()->refund_completed);
        $this->assertNotNull($this->guest->fresh());
        $this->assertNotNull($paymentMethod->fresh());
        $this->assertNotNull($message->fresh());
        $this->assertDatabaseMissing('users', ['email' => 'x@example.com']);
    }

    public function test_receptionist_can_open_own_pages(): void
    {
        foreach ($this->receptionistPages() as $url) {
            $this->actingAs($this->receptionist)->get($url)->assertOk();
        }
    }

    /**
     * Thay cho "lễ tân xác nhận đơn" và "lễ tân duyệt minh chứng": hai thao tác này đã bỏ.
     * Lễ tân vẫn thu cọc tại quầy cho đơn đang chờ cọc; thu đủ thì đơn tự chuyển "Đã xác nhận".
     */
    public function test_receptionist_can_collect_deposit_at_counter(): void
    {
        $booking = Booking::factory()->create(['user_id' => $this->guest->id, 'status' => 'awaiting_deposit', 'deposit_amount' => 300000]);
        $payment = $this->createDepositPayment($booking, 'unpaid');

        $this->actingAs($this->receptionist)
            ->post(route('host.payments.record.store', $booking), [
                'amount' => 300000,
                'method' => 'banking',
                'reference_code' => 'FT-QUAY-01',
                'received_confirmed' => '1',
                'idempotency_key' => 'counter-deposit',
                'action' => 'confirm',
            ])
            ->assertSessionHas('success');

        $this->assertSame('paid', $payment->fresh()->status);
        $this->assertSame('confirmed', $booking->fresh()->status);
    }

    public function test_receptionist_cannot_confirm_booking_or_approve_proof_anymore(): void
    {
        $this->assertFalse(Route::has('host.bookings.confirm'));
        $this->assertFalse(Route::has('host.payments.confirm'));

        $booking = Booking::factory()->create(['user_id' => $this->guest->id, 'status' => 'awaiting_deposit']);
        $this->actingAs($this->receptionist)->post('/host/bookings/'.$booking->id.'/confirm')->assertNotFound();
        $this->assertSame('awaiting_deposit', $booking->fresh()->status);
    }

    public function test_receptionist_can_cancel_booking(): void
    {
        $booking = Booking::factory()->create(['user_id' => $this->guest->id, 'status' => 'awaiting_deposit']);

        $this->actingAs($this->receptionist)
            ->post(route('host.bookings.cancel', $booking), ['reason' => 'Khách gọi điện báo huỷ'])
            ->assertSessionHas('success');

        $this->assertSame('cancelled', $booking->fresh()->status);
        $this->assertSame('host', $booking->cancellation->cancelled_by_type);
        $this->assertSame($this->receptionist->id, $booking->cancellation->cancelled_by_user_id);
    }

    public function test_receptionist_can_reopen_cleaned_room(): void
    {
        $room = Room::factory()->create(['status' => 'cleaning']);

        $this->actingAs($this->receptionist)
            ->post(route('host.rooms.available', $room))
            ->assertRedirect(route('host.rooms.index'));

        $this->assertSame('available', $room->fresh()->status);
    }

    public function test_receptionist_can_reply_contact_message(): void
    {
        Mail::fake();
        $message = ContactMessage::create(['name' => 'Khách', 'email' => 'khach@example.com', 'message' => 'Xin chào', 'status' => 'unread']);

        $this->actingAs($this->receptionist)
            ->post(route('host.contact-messages.send-reply', $message), ['reply_message' => 'Cảm ơn bạn đã liên hệ'])
            ->assertSessionHasNoErrors();

        $this->assertSame('replied', $message->fresh()->status);
    }

    public function test_host_can_open_both_host_only_and_receptionist_pages(): void
    {
        foreach ([...$this->hostOnlyPages(), ...$this->receptionistPages()] as $url) {
            $this->actingAs($this->host)->get($url)->assertOk();
        }
    }

    public function test_guest_is_blocked_from_staff_area(): void
    {
        foreach ([route('host.bookings.index'), route('host.rooms.index'), route('host.dashboard')] as $url) {
            $this->actingAs($this->guest)->get($url)->assertForbidden();
        }
    }

    public function test_host_entry_redirects_by_role(): void
    {
        $this->actingAs($this->host)->get('/host')->assertRedirect(route('host.dashboard'));
        $this->actingAs($this->receptionist)->get('/host')->assertRedirect(route('host.bookings.index'));
    }

    public function test_sidebar_hides_host_only_links_from_receptionist(): void
    {
        $hostOnlyLinks = [
            route('host.dashboard'),
            route('host.users.index'),
            route('host.payment-methods.index'),
            route('host.reviews.index'),
            route('host.hotel-settings.index'),
            route('host.register-host.create'),
        ];

        $receptionistView = $this->actingAs($this->receptionist)->get(route('host.bookings.index'))->assertOk();
        $hostView = $this->actingAs($this->host)->get(route('host.bookings.index'))->assertOk();

        foreach ($hostOnlyLinks as $link) {
            $receptionistView->assertDontSee('href="'.$link.'"', false);
            $hostView->assertSee('href="'.$link.'"', false);
        }

        $receptionistView->assertSee('href="'.route('host.payments.bookings').'"', false);
    }

    public function test_room_list_hides_edit_and_delete_from_receptionist(): void
    {
        $room = Room::factory()->create(['status' => 'cleaning']);

        $this->actingAs($this->receptionist)->get(route('host.rooms.index'))
            ->assertOk()
            ->assertSee(route('host.rooms.available', $room), false)
            ->assertDontSee(route('host.rooms.edit', $room), false)
            ->assertDontSee(route('host.rooms.create'), false);
    }

    public function test_host_can_create_receptionist_account(): void
    {
        Notification::fake();

        $this->actingAs($this->host)
            ->post(route('host.register-host.store'), [
                'full_name' => 'Lễ Tân Mới',
                'email' => 'letan-moi@example.com',
                'role' => 'receptionist',
            ])
            ->assertRedirect(route('host.users.index'));

        $this->assertSame('receptionist', User::where('email', 'letan-moi@example.com')->value('role'));
        $this->assertAuthenticatedAs($this->host);
    }

    public function test_staff_account_role_cannot_be_guest(): void
    {
        $this->actingAs($this->host)
            ->post(route('host.register-host.store'), [
                'full_name' => 'Sai Vai Trò',
                'email' => 'sai@example.com',
                'role' => 'guest',
            ])
            ->assertSessionHasErrors('role');

        $this->assertDatabaseMissing('users', ['email' => 'sai@example.com']);
    }

    public function test_user_list_can_filter_receptionists(): void
    {
        $this->actingAs($this->host)
            ->get(route('host.users.index', ['role' => 'receptionist']))
            ->assertOk()
            ->assertSee($this->receptionist->email)
            ->assertDontSee($this->guest->email);
    }

    public function test_new_booking_notifies_host_and_receptionist(): void
    {
        Notification::fake();
        $room = Room::factory()->create(['capacity' => 2]);

        $this->actingAs($this->guest)->post(route('guest.bookings.store', $room), [
            'check_in_date' => now()->addDays(5)->toDateString(),
            'check_out_date' => now()->addDays(7)->toDateString(),
            'guest_count' => 1,
            'contact_name' => 'Khách',
            'contact_phone' => '0900000000',
            'contact_email' => null,
            'action' => 'confirm',
        ])->assertRedirect();
        $this->assertSame(1, Booking::count());

        // Luồng mới: đơn mới chỉ báo cho nhân viên khi khách đã thanh toán cọc VNPay (cần xếp phòng), không báo lúc mới giữ chỗ.
        Notification::assertNothingSent();

        $this->get(route('vnpay.ipn', $this->vnpayResult(Booking::sole()->depositPayment)))->assertJson(['RspCode' => '00']);

        Notification::assertSentTo([$this->host, $this->receptionist], SystemNotification::class,
            fn (SystemNotification $notification) => $notification->title === 'Đơn mới cần xếp phòng');
    }
}

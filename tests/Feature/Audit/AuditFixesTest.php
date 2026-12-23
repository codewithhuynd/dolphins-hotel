<?php

namespace Tests\Feature\Audit;

use App\Models\Booking;
use App\Models\BookingCancellation;
use App\Models\HotelSetting;
use App\Models\Payment;
use App\Models\Room;
use App\Models\User;
use App\Services\BookingExpiryService;
use App\Services\DepositPaymentService;
use App\Services\PaymentRecordingService;
use App\Services\RefundService;
use App\Services\StatisticsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class AuditFixesTest extends TestCase
{
    use RefreshDatabase;

    private function recordPayment(Booking $booking, int $amount, User $staff): void
    {
        app(PaymentRecordingService::class)->record($booking, [
            'amount' => $amount,
            'method' => 'cash',
            'idempotency_key' => (string) Str::uuid(),
        ], $staff->id);
    }

    public function test_bug01_dashboard_revenue_counts_every_collected_payment(): void
    {
        $staff = User::factory()->create(['role' => 'receptionist']);
        $booking = Booking::factory()->create([
            'status' => 'checked_in', 'total_price' => 1000000, 'deposit_amount' => 300000,
            'check_in_date' => today()->toDateString(), 'check_out_date' => today()->addDay()->toDateString(),
        ]);
        Payment::factory()->create(['booking_id' => $booking->id, 'amount' => 300000, 'status' => 'paid', 'paid_at' => now()]);
        $this->recordPayment($booking, 700000, $staff);

        $stats = app(StatisticsService::class)->forPeriod(today()->subDay(), today());

        $this->assertSame(1000000.0, (float) $stats['totalRevenue']);
        $this->assertSame(1000000.0, (float) $stats['collectedTotal']);
    }

    public function test_bug02_refunds_come_from_refund_ledger_and_reduce_revenue(): void
    {
        $host = User::factory()->create(['role' => 'host']);
        $booking = Booking::factory()->create(['status' => 'awaiting_deposit']);
        Payment::factory()->create(['booking_id' => $booking->id, 'amount' => 300000, 'status' => 'unpaid']);
        $this->recordPayment($booking, 300000, $host);

        $this->actingAs($host)->post(route('host.bookings.cancel', $booking), ['reason' => 'Khách sạn hủy để bảo trì gấp']);

        app(RefundService::class)->record($booking->fresh(), [
            'source' => 'tx:'.$booking->transactions()->value('id'), 'amount' => 100000, 'method' => 'cash',
            'idempotency_key' => (string) Str::uuid(),
        ], $host);

        $stats = app(StatisticsService::class)->forPeriod(today()->subDay(), today());

        $this->assertSame(100000.0, (float) $stats['refundTotal']);
        $this->assertSame(200000.0, (float) $stats['totalRevenue']);
    }

    public function test_bug03_overdue_pending_cash_deposit_expires(): void
    {
        $booking = Booking::factory()->create(['status' => 'awaiting_deposit']);
        $deposit = Payment::factory()->create([
            'booking_id' => $booking->id, 'amount' => 300000,
            'status' => 'unpaid', 'deposit_deadline' => now()->subHour(),
        ]);

        app(DepositPaymentService::class)->expireOverduePayments();

        $booking->refresh();
        $this->assertSame('cancelled', $booking->status);
        $this->assertSame('expired', $deposit->fresh()->status);
        $this->assertSame(BookingCancellation::BY_SYSTEM, $booking->cancellation->cancelled_by_type);
        $this->assertNull($booking->room->unavailableReason($booking->check_in_date->toDateString(), $booking->check_out_date->toDateString()));
    }

    /**
     * Trước đây khoản cọc đã gửi minh chứng chuyển khoản thì không tự hủy. Luồng mới không còn minh chứng:
     * chưa nhận được tiền (VNPay/tại quầy) trước hạn thì đơn tự hủy.
     */
    public function test_bug03_unpaid_deposit_past_deadline_is_auto_cancelled(): void
    {
        $booking = Booking::factory()->create(['status' => 'awaiting_deposit']);
        Payment::factory()->create([
            'booking_id' => $booking->id, 'amount' => 300000,
            'status' => 'unpaid', 'deposit_deadline' => now()->subHour(),
        ]);

        app(DepositPaymentService::class)->expireOverduePayments();

        $this->assertSame('cancelled', $booking->fresh()->status);
    }

    public function test_bug04_partially_paid_expired_booking_gets_refund_record(): void
    {
        $staff = User::factory()->create(['role' => 'receptionist']);
        $booking = Booking::factory()->create(['status' => 'awaiting_deposit']);
        Payment::factory()->create([
            'booking_id' => $booking->id, 'amount' => 300000,
            'status' => 'unpaid', 'deposit_deadline' => now()->addHour(),
        ]);
        $this->recordPayment($booking, 100000, $staff);

        $this->travel(2)->hours();
        app(DepositPaymentService::class)->expireOverduePayments();

        $booking->refresh();
        $this->assertSame('cancelled', $booking->status);
        $this->assertSame(100000.0, (float) $booking->cancellation->refund_amount);
        $this->assertNull(app(RefundService::class)->blockReason($booking));
        $this->assertTrue($booking->cancellation->awaitsGuestBankInfo());
    }

    public function test_bug05_no_show_keeps_deposit_and_refunds_the_rest(): void
    {
        $booking = Booking::factory()->create([
            'status' => 'confirmed', 'total_price' => 1000000, 'deposit_amount' => 300000,
            'check_in_date' => today()->subDays(3)->toDateString(), 'check_out_date' => today()->subDay()->toDateString(),
        ]);
        Payment::factory()->create(['booking_id' => $booking->id, 'amount' => 1000000, 'status' => 'paid', 'paid_at' => now()]);

        app(BookingExpiryService::class)->markNoShows();

        $cancellation = $booking->fresh()->cancellation;
        $this->assertSame('cancelled', $booking->fresh()->status);
        $this->assertSame(BookingCancellation::BY_SYSTEM, $cancellation->cancelled_by_type);
        $this->assertSame(300000.0, (float) $cancellation->forfeited_amount);
        $this->assertSame(700000.0, (float) $cancellation->refund_amount);
    }

    /** "Chờ xác nhận" đã bỏ: đơn giữ chỗ quá hạn thanh toán cọc là trường hợp hệ thống tự hủy thay thế. */
    public function test_expired_hold_gets_system_cancellation_record(): void
    {
        $booking = Booking::factory()->create(['status' => 'awaiting_deposit', 'booked_at' => now()->subMinutes(20)]);
        Payment::factory()->create(['booking_id' => $booking->id, 'status' => 'unpaid', 'deposit_deadline' => now()->subMinutes(5)]);

        app(DepositPaymentService::class)->expireOverduePayments();

        $this->assertSame('cancelled', $booking->fresh()->status);
        $this->assertTrue($booking->fresh()->cancellation->refund_completed);
        $this->assertSame('Hệ thống tự động', $booking->fresh()->cancellation->cancelledByTypeLabel());
    }

    public function test_guest_submits_refund_bank_for_system_cancellation(): void
    {
        $guest = User::factory()->create();
        $booking = Booking::factory()->create(['user_id' => $guest->id, 'status' => 'cancelled']);
        BookingCancellation::create([
            'booking_id' => $booking->id, 'cancelled_by_type' => 'system', 'reason' => 'Quá hạn cọc',
            'refund_amount' => 100000, 'cancelled_at' => now(),
        ]);

        $this->actingAs($guest)->get(route('guest.bookings.show', $booking))->assertSee('Gửi thông tin nhận hoàn tiền');

        $this->post(route('guest.bookings.refund-bank', $booking), [
            'bank_name' => 'V', 'bank_account_number' => '12', 'bank_account_name' => 'A1',
        ])->assertSessionHasErrors(['bank_name', 'bank_account_number', 'bank_account_name']);

        $this->post(route('guest.bookings.refund-bank', $booking), [
            'bank_name' => 'Vietcombank', 'bank_account_number' => '0123456789', 'bank_account_name' => 'Nguyen Van A',
        ])->assertSessionHas('success');

        $this->assertSame('0123456789', $booking->cancellation->fresh()->bank_account_number);
    }

    public function test_bug07_early_check_out_releases_remaining_nights(): void
    {
        $staff = User::factory()->create(['role' => 'receptionist']);
        $room = Room::factory()->create(['status' => 'occupied']);
        $booking = Booking::factory()->create([
            'room_id' => $room->id, 'status' => 'checked_in', 'total_price' => 1000000, 'deposit_amount' => 300000,
            'check_in_date' => today()->subDay()->toDateString(), 'check_out_date' => today()->addDays(3)->toDateString(),
        ]);
        Payment::factory()->create(['booking_id' => $booking->id, 'amount' => 1000000, 'status' => 'paid', 'paid_at' => now()]);

        $this->actingAs($staff)->post(route('host.bookings.check-out', $booking))->assertSessionHas('success')->assertSessionHas('invoice_url');

        $booking->refresh();
        $this->assertSame('completed', $booking->status);
        $this->assertTrue($booking->check_out_date->isToday());
        $this->assertSame(today()->addDays(3)->toDateString(), $booking->original_check_out_date->toDateString());
        $this->assertSame(4, $booking->nights());
        $this->assertSame(1, $booking->stayedNights());
        $this->assertSame($staff->id, $booking->checked_out_by_user_id);
        $this->assertNull($room->fresh()->unavailableReason(today()->addDay()->toDateString(), today()->addDays(3)->toDateString()));

        $this->post(route('host.bookings.check-out', $booking))->assertSessionHas('error');
    }

    public function test_bug07_same_day_departure_keeps_at_least_one_night(): void
    {
        $staff = User::factory()->create(['role' => 'receptionist']);
        $room = Room::factory()->create(['status' => 'occupied']);
        $booking = Booking::factory()->create([
            'room_id' => $room->id, 'status' => 'checked_in', 'total_price' => 1000000, 'deposit_amount' => 300000,
            'check_in_date' => today()->toDateString(), 'check_out_date' => today()->addDays(3)->toDateString(),
        ]);
        Payment::factory()->create(['booking_id' => $booking->id, 'amount' => 1000000, 'status' => 'paid', 'paid_at' => now()]);

        $this->actingAs($staff)->post(route('host.bookings.check-out', $booking))->assertSessionHas('success');

        $booking->refresh();
        $this->assertTrue($booking->check_out_date->gt($booking->check_in_date));
        $this->assertSame(today()->addDay()->toDateString(), $booking->check_out_date->toDateString());
        $this->assertNull($room->fresh()->unavailableReason(today()->addDay()->toDateString(), today()->addDays(3)->toDateString()));
    }

    public function test_bug08_room_type_capacity_cannot_drop_below_active_booking(): void
    {
        // Sức chứa nay thuộc loại phòng (giai đoạn 1), nên kiểm tra chuyển sang form sửa loại phòng.
        $host = User::factory()->create(['role' => 'host']);
        $room = Room::factory()->create(['capacity' => 4]);
        $type = $room->roomType;
        $booking = Booking::factory()->create(['room_id' => $room->id, 'status' => 'confirmed', 'guest_count' => 4]);
        $form = ['name' => $type->name, 'price' => 500000, 'is_active' => '1'];

        $this->actingAs($host)->put(route('host.room-types.update', $type), $form + ['capacity' => 2])
            ->assertSessionHasErrors(['capacity' => 'Không thể giảm sức chứa xuống 2 khách: đặt phòng '.$booking->booking_code
                .' ('.$booking->check_in_date->format('d/m/Y').') có 4 khách.']);
        $this->assertSame(4, $type->fresh()->capacity);

        $this->put(route('host.room-types.update', $type), $form + ['capacity' => 5])->assertSessionHasNoErrors();
        $this->assertSame(5, $room->fresh()->capacity);
    }

    public function test_bug09_guest_pending_requests_and_nights_are_limited(): void
    {
        config(['hotel.max_pending_bookings_per_guest' => 3, 'hotel.max_nights_online' => 30]);
        $guest = User::factory()->create();
        $rooms = Room::factory()->count(4)->create();
        $form = fn (int $nights) => [
            'action' => 'confirm', 'guest_count' => 1, 'contact_name' => 'Nguyen Van A', 'contact_phone' => '0901234567',
            'check_in_date' => today()->addDays(5)->toDateString(), 'check_out_date' => today()->addDays(5 + $nights)->toDateString(),
        ];

        $this->actingAs($guest)->post(route('guest.bookings.store', $rooms[0]), $form(31))->assertSessionHasErrors('check_out_date');

        foreach ($rooms->take(3) as $room) {
            $this->post(route('guest.bookings.store', $room), $form(2))->assertSessionHasNoErrors();
        }

        $this->post(route('guest.bookings.store', $rooms[3]), $form(2))->assertSessionHasErrors('room');
        $this->assertSame(3, Booking::where('user_id', $guest->id)->count());
    }

    public function test_bug10_bug12_staff_sees_attention_list(): void
    {
        $staff = User::factory()->create(['role' => 'receptionist']);
        $overdue = Booking::factory()->create([
            'status' => 'checked_in', 'room_id' => Room::factory()->create(['status' => 'occupied']),
            'check_in_date' => today()->subDays(3)->toDateString(), 'check_out_date' => today()->subDay()->toDateString(),
        ]);
        // Mục "Minh chứng cọc chưa được duyệt" đã bỏ cùng luồng duyệt minh chứng.
        $this->actingAs($staff)->get(route('host.bookings.index'))
            ->assertSee('Khách ở quá hạn trả phòng')
            ->assertSee($overdue->booking_code)
            ->assertDontSee('Minh chứng cọc chưa được duyệt');

        $this->get(route('host.stays.index'))->assertSee('Quá hạn trả phòng');
        $this->get(route('host.bookings.show', $overdue))->assertSee('Khách đã quá ngày trả phòng');
    }

    public function test_bug12_overdue_stay_blocks_same_day_arrival(): void
    {
        $room = Room::factory()->create(['status' => 'occupied']);
        $overdue = Booking::factory()->create([
            'room_id' => $room->id, 'status' => 'checked_in',
            'check_in_date' => today()->subDays(3)->toDateString(), 'check_out_date' => today()->subDay()->toDateString(),
        ]);

        $this->assertNotNull($room->unavailableReason(today()->toDateString(), today()->addDay()->toDateString()));
        $this->assertSame(0, Room::availableBetween(today()->toDateString(), today()->addDay()->toDateString())->count());
        $this->assertNull($room->unavailableReason(today()->addDay()->toDateString(), today()->addDays(2)->toDateString()));

        $next = Booking::factory()->create([
            'room_id' => $room->id, 'status' => 'confirmed', 'assigned_at' => now(),
            'check_in_date' => today()->toDateString(), 'check_out_date' => today()->addDay()->toDateString(),
        ]);
        $messages = array_column($next->checkInProblems(), 1);
        $this->assertTrue(collect($messages)->contains(fn ($m) => str_contains($m, $overdue->booking_code.' ở quá hạn trả phòng')));
    }

    public function test_ux11_online_booking_is_not_assigned_until_receptionist_picks_a_room(): void
    {
        // Nhận xét 6: khách chỉ chọn loại phòng, nên đơn online chưa có phòng cho tới khi lễ tân xếp phòng.
        $booking = Booking::factory()->create([
            'room_id' => null, 'status' => 'confirmed',
            'check_in_date' => today()->toDateString(), 'check_out_date' => today()->addDay()->toDateString(),
        ]);

        $this->assertNull($booking->assigned_at);
        $this->assertContains('assignment', array_column($booking->checkInProblems(), 0));
    }

    /** Thay cho "duyệt minh chứng phải đủ cọc": lễ tân thu cọc tại quầy, chỉ thu đủ tiền cọc đơn mới chuyển "Đã xác nhận". */
    public function test_bug14_counter_deposit_confirms_only_when_full(): void
    {
        $staff = User::factory()->create(['role' => 'receptionist']);
        $booking = Booking::factory()->create(['status' => 'awaiting_deposit']);
        $deposit = Payment::factory()->create(['booking_id' => $booking->id, 'amount' => 300000, 'status' => 'unpaid', 'deposit_deadline' => now()->addDay()]);
        $record = fn (array $data) => $this->actingAs($staff)->post(route('host.payments.record.store', $booking), $data + [
            'method' => 'cash', 'received_confirmed' => '1', 'idempotency_key' => (string) Str::uuid(), 'action' => 'confirm',
        ]);

        $this->actingAs($staff)->post(route('host.payments.record.store', $booking), ['amount' => 200000, 'method' => 'banking', 'idempotency_key' => 'k0', 'action' => 'confirm'])
            ->assertSessionHasErrors(['reference_code', 'received_confirmed']);

        $record(['amount' => 100000])->assertSessionHas('success');
        $record(['amount' => 50000])->assertSessionHas('success');
        $this->assertSame('awaiting_deposit', $booking->fresh()->status);
        $this->assertSame('unpaid', $deposit->fresh()->status);
        $this->assertSame(150000.0, $booking->fresh()->depositShortfall());

        $record(['amount' => 150000])->assertSessionHas('success');
        $this->assertSame('confirmed', $booking->fresh()->status);
        $this->assertSame('paid', $deposit->fresh()->status);
        $this->assertSame(300000.0, $booking->fresh()->paidAmount());
    }

    public function test_sec01_old_public_proofs_are_moved_to_private_disk(): void
    {
        Storage::fake('public');
        Storage::fake('local');
        // Ảnh minh chứng thanh toán của khách đã bỏ; còn ảnh minh chứng hoàn tiền của khách sạn.
        Storage::disk('public')->put('refund_proofs/old.jpg', 'image-bytes');

        $guest = User::factory()->create();
        $booking = Booking::factory()->create(['user_id' => $guest->id, 'status' => 'cancelled']);
        $cancellation = BookingCancellation::create([
            'booking_id' => $booking->id, 'cancelled_by_type' => BookingCancellation::BY_HOST, 'reason' => 'Thử',
            'refund_amount' => 300000, 'refund_completed' => true, 'refund_proof_image' => 'refund_proofs/old.jpg', 'cancelled_at' => now(),
        ]);

        $this->artisan('proofs:make-private')->assertSuccessful();

        Storage::disk('public')->assertMissing('refund_proofs/old.jpg');
        Storage::disk('local')->assertExists('refund_proofs/old.jpg');
        $this->actingAs($guest)->get(route('files.refund-proof', $cancellation))->assertOk();
    }

    public function test_sec02_map_embed_only_accepts_google_maps(): void
    {
        $this->assertSame('https://www.google.com/maps/embed?pb=abc',
            HotelSetting::extractMapEmbedUrl('<iframe src="https://www.google.com/maps/embed?pb=abc" width="600"></iframe>'));
        $this->assertNull(HotelSetting::extractMapEmbedUrl('<iframe src="https://evil.example/x"></iframe><script>alert(1)</script>'));
        $this->assertNull(HotelSetting::extractMapEmbedUrl('javascript:alert(1)'));

        HotelSetting::current()->update(['google_map_embed' => '<script>alert("xss")</script>']);
        $this->get(route('home'))->assertOk()->assertDontSee('<script>alert("xss")</script>', false);
    }

    public function test_check06_deleted_room_pages_still_render(): void
    {
        $host = User::factory()->create(['role' => 'host']);
        $guest = User::factory()->create();
        $booking = Booking::factory()->create(['user_id' => $guest->id, 'status' => 'completed']);
        Payment::factory()->create(['booking_id' => $booking->id, 'amount' => 1000000, 'status' => 'paid', 'paid_at' => now()]);

        $this->actingAs($host)->delete(route('host.rooms.destroy', $booking->room_id))->assertRedirect();

        $this->actingAs($guest)->get(route('guest.bookings.show', $booking))->assertOk();
        $this->actingAs($guest)->get(route('guest.bookings.invoice', $booking))->assertOk();
        foreach (['host.bookings.show', 'host.payments.record', 'host.check-in.show', 'host.room-assignments.show', 'host.stays.show', 'host.refunds.show', 'host.bookings.invoice'] as $name) {
            $this->assertNotSame(500, $this->actingAs($host)->get(route($name, $booking))->status(), $name);
        }
        $this->actingAs($host)->get(route('host.dashboard'))->assertOk();
    }

    public function test_check15_guest_cannot_touch_other_guests_data(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $booking = Booking::factory()->create(['user_id' => $owner->id, 'status' => 'completed']);
        $payment = Payment::factory()->create(['booking_id' => $booking->id, 'amount' => 300000, 'status' => 'paid']);

        $this->actingAs($other)->get(route('guest.bookings.show', $booking))->assertForbidden();
        $this->actingAs($other)->get(route('guest.bookings.invoice', $booking))->assertForbidden();
        $this->actingAs($other)->post(route('guest.bookings.refund-bank', $booking), [])->assertForbidden();
        $this->actingAs($other)->get(route('guest.payments.show', $payment))->assertForbidden();
        $this->actingAs($other)->post(route('host.bookings.charges.store', $booking), [])->assertForbidden();
        $this->actingAs($other)->get(route('host.bookings.invoice', $booking))->assertForbidden();
    }
}

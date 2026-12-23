<?php

namespace Tests\Feature\Host;

use App\Models\Booking;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HostListFilterTest extends TestCase
{
    use RefreshDatabase;

    public function test_host_can_search_and_filter_bookings(): void
    {
        $host = User::factory()->create(['role' => 'host']);
        $match = Booking::factory()->create(['booking_code' => 'BK-TIMTHAY1', 'status' => 'awaiting_deposit']);
        $other = Booking::factory()->create(['booking_code' => 'BK-KHAC0002', 'status' => 'awaiting_deposit']);
        $cancelled = Booking::factory()->create(['booking_code' => 'BK-TIMTHAY2', 'status' => 'cancelled']);

        $this->actingAs($host)
            ->get(route('host.bookings.index', ['q' => 'TIMTHAY', 'status' => 'awaiting_deposit']))
            ->assertOk()
            ->assertSee($match->booking_code)
            ->assertDontSee($other->booking_code)
            ->assertDontSee($cancelled->booking_code);
    }

    public function test_host_can_filter_bookings_by_check_in_date(): void
    {
        $host = User::factory()->create(['role' => 'host']);
        $early = Booking::factory()->create(['check_in_date' => '2030-01-05', 'check_out_date' => '2030-01-06']);
        $late = Booking::factory()->create(['check_in_date' => '2030-03-05', 'check_out_date' => '2030-03-06']);

        $this->actingAs($host)
            ->get(route('host.bookings.index', ['from' => '2030-01-01', 'to' => '2030-01-31']))
            ->assertOk()
            ->assertSee($early->booking_code)
            ->assertDontSee($late->booking_code);
    }

    public function test_bookings_list_is_paginated(): void
    {
        $host = User::factory()->create(['role' => 'host']);
        Booking::factory()->count(16)->create();

        $response = $this->actingAs($host)->get(route('host.bookings.index'));

        $response->assertOk();
        $this->assertSame(15, $response->viewData('bookings')->count());
        $this->assertSame(16, $response->viewData('bookings')->total());
    }

    // Khoản cọc nay chỉ có một loại (bỏ loại "thanh toán cuối") nên chỉ còn lọc theo trạng thái.
    public function test_host_can_filter_payments_by_status(): void
    {
        $host = User::factory()->create(['role' => 'host']);
        $paidDeposit = Payment::factory()->create(['status' => 'paid']);
        $unpaidDeposit = Payment::factory()->create(['status' => 'unpaid']);

        $this->actingAs($host)
            ->get(route('host.payments.index', ['status' => 'paid']))
            ->assertOk()
            ->assertSee($paidDeposit->booking->booking_code)
            ->assertDontSee($unpaidDeposit->booking->booking_code);
    }

    public function test_host_can_search_users(): void
    {
        $host = User::factory()->create(['role' => 'host']);
        $match = User::factory()->create(['role' => 'guest', 'email' => 'nguyen.timthay@example.com']);
        $other = User::factory()->create(['role' => 'guest', 'email' => 'khac@example.com']);

        $this->actingAs($host)
            ->get(route('host.users.index', ['q' => 'timthay']))
            ->assertOk()
            ->assertSee($match->email)
            ->assertDontSee($other->email);
    }

    public function test_invalid_filter_value_is_rejected(): void
    {
        $host = User::factory()->create(['role' => 'host']);

        $this->actingAs($host)
            ->get(route('host.bookings.index', ['status' => 'khong-hop-le']))
            ->assertSessionHasErrors('status');
    }
}

<?php

namespace Tests\Feature\Payment;

use App\Models\PaymentMethod;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PaymentMethodTest extends TestCase
{
    use RefreshDatabase;

    public function test_payment_method_type_must_be_supported(): void
    {
        $host = User::factory()->create(['role' => 'host']);

        $this->actingAs($host)
            ->post(route('host.payment-methods.store'), ['name' => 'Lạ', 'type' => 'Cash '])
            ->assertSessionHasErrors('type');

        $this->assertSame(0, PaymentMethod::count());
    }

    public function test_host_can_create_two_bank_accounts(): void
    {
        $host = User::factory()->create(['role' => 'host']);

        foreach (['Vietcombank', 'Techcombank'] as $bank) {
            $this->actingAs($host)
                ->post(route('host.payment-methods.store'), [
                    'name' => $bank,
                    'type' => 'bank_transfer',
                    'bank_name' => $bank,
                    'is_active' => '1',
                ])
                ->assertSessionHasNoErrors();
        }

        $this->assertSame(2, PaymentMethod::where('type', 'bank_transfer')->count());
    }
}

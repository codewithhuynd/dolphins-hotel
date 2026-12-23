<?php

namespace Database\Factories;

use App\Models\Booking;
use App\Models\Payment;
use Illuminate\Database\Eloquent\Factories\Factory;

class PaymentFactory extends Factory
{
    protected $model = Payment::class;

    public function definition(): array
    {
        return [
            'booking_id' => Booking::factory(),
            'transaction_code' => 'DEP-'.strtoupper(fake()->unique()->bothify('########')),
            'amount' => 300000,
            'status' => 'unpaid',
            'deposit_deadline' => now()->addMinutes(15),
        ];
    }
}

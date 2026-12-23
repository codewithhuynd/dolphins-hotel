<?php

namespace Database\Factories;

use App\Models\RoomType;
use Illuminate\Database\Eloquent\Factories\Factory;

class RoomTypeFactory extends Factory
{
    protected $model = RoomType::class;

    public function definition(): array
    {
        return [
            'name' => 'Loại '.strtoupper(fake()->unique()->bothify('??##')),
            'description' => fake()->sentence(),
            'price' => 500000,
            'capacity' => 2,
            'is_active' => true,
        ];
    }
}

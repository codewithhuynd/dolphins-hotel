<?php

namespace Database\Factories;

use App\Models\Room;
use App\Models\RoomType;
use Illuminate\Database\Eloquent\Factories\Factory;

class RoomFactory extends Factory
{
    protected $model = Room::class;

    public function definition(): array
    {
        return [
            // Giá, sức chứa, tên thuộc về loại phòng. Để test cũ viết gọn, có thể truyền
            // 'price' / 'capacity' / 'room_name' khi tạo phòng: factory sẽ tạo loại phòng tương ứng.
            'room_type_id' => fn (array $attributes) => RoomType::factory()->create(array_filter([
                'price' => $attributes['price'] ?? null,
                'capacity' => $attributes['capacity'] ?? null,
                'name' => isset($attributes['room_name']) && ! RoomType::where('name', $attributes['room_name'])->exists()
                    ? $attributes['room_name']
                    : null,
            ], fn ($value) => $value !== null))->id,
            'room_code' => 'R-'.strtoupper(fake()->unique()->bothify('####')),
            'floor' => 1,
            'note' => null,
            'status' => 'available',
        ];
    }

    public function ofType(RoomType $type): static
    {
        return $this->state(['room_type_id' => $type->id]);
    }
}

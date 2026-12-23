<?php

namespace Database\Seeders;

use App\Models\Room;
use App\Models\RoomType;
use Illuminate\Database\Seeder;

/**
 * Khách sạn mẫu: 1 cơ sở, 4 tầng, 20 phòng, 4 loại phòng.
 */
class RoomSeeder extends Seeder
{
    public const TYPES = [
        'Standard' => [
            'capacity' => 2,
            'price' => 500000,
            'description' => 'Phòng tiêu chuẩn 22m², 1 giường đôi hoặc 2 giường đơn, phòng tắm vòi sen, máy lạnh, TV, wifi.',
            'rooms' => [1 => ['A101', 'A102', 'A103', 'A104'], 2 => ['A201', 'A202', 'A203', 'A204']],
        ],
        'Family' => [
            'capacity' => 3,
            'price' => 650000,
            'description' => 'Phòng gia đình 28m², 1 giường đôi + 1 giường đơn, phù hợp gia đình có trẻ nhỏ.',
            'rooms' => [1 => ['B101', 'B102'], 2 => ['B201', 'B202']],
        ],
        'Deluxe' => [
            'capacity' => 4,
            'price' => 850000,
            'description' => 'Phòng Deluxe 35m², 2 giường đôi, ban công, bồn tắm, khu vực ngồi làm việc.',
            'rooms' => [3 => ['C301', 'C302', 'C303', 'C304', 'C305', 'C306']],
        ],
        'Suite' => [
            'capacity' => 6,
            'price' => 1500000,
            'description' => 'Suite 60m² ở tầng cao nhất, phòng khách riêng, 2 phòng ngủ, bếp nhỏ, view toàn thành phố.',
            'rooms' => [4 => ['D401', 'D402']],
        ],
    ];

    public const NOTES = [
        'A101' => 'Gần thang máy',
        'A104' => 'Cửa sổ hướng vườn',
        'A204' => 'Yên tĩnh, cuối hành lang',
        'B101' => 'Có giường phụ cho trẻ em',
        'C301' => 'Hướng biển',
        'C302' => 'Hướng biển',
        'C306' => 'Gần thang máy, hơi ồn giờ cao điểm',
        'D401' => 'Hướng biển, góc 2 mặt kính',
    ];

    public function run(): void
    {
        foreach (self::TYPES as $name => $type) {
            $roomType = RoomType::updateOrCreate(['name' => $name], [
                'capacity' => $type['capacity'],
                'price' => $type['price'],
                'description' => $type['description'],
                'is_active' => true,
            ]);

            foreach ($type['rooms'] as $floor => $codes) {
                foreach ($codes as $code) {
                    Room::updateOrCreate(['room_code' => $code], [
                        'room_type_id' => $roomType->id,
                        'floor' => $floor,
                        'note' => self::NOTES[$code] ?? null,
                        'status' => 'available',
                    ]);
                }
            }
        }
    }
}

<?php

namespace Database\Seeders;

use App\Models\HotelSetting;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // Cài đặt mặc định: tên khách sạn, giờ nhận 14:00 / trả 12:00, tỷ lệ cọc 30%.
        HotelSetting::query()->firstOrCreate([], HotelSetting::DEFAULTS);

        $this->call([
            UserSeeder::class,
            RoomSeeder::class,
            // Đơn đặt phòng mẫu đủ mọi trạng thái của luồng mới, cọc VNPay/tại quầy, đánh giá, nội dung trang.
            DemoDataSeeder::class,
        ]);
    }
}

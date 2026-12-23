<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            UserSeeder::class,
            RoomSeeder::class,
            // Đơn đặt phòng mẫu đủ mọi trạng thái của luồng mới, cọc VNPay/tại quầy, đánh giá, nội dung trang.
            DemoDataSeeder::class,
        ]);
    }
}

<?php

namespace Database\Seeders;

use App\Models\HotelSetting;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        HotelSetting::query()->firstOrCreate([], HotelSetting::DEFAULTS);

        $this->call([
            UserSeeder::class,
            RoomSeeder::class,
            DemoDataSeeder::class,
        ]);
    }
}

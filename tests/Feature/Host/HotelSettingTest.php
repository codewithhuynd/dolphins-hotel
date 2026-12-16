<?php

namespace Tests\Feature\Host;

use App\Models\HotelSetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class HotelSettingTest extends TestCase
{
    use RefreshDatabase;

    public function test_updating_hotel_settings_refreshes_cached_deposit_percent(): void
    {
        $setting = HotelSetting::create([
            'deposit_percent' => 30,
            'hero_title' => 'Hotel',
            'hero_description' => 'Mô tả',
        ]);

        $this->assertSame(30.0, getSetting('deposit_percent'));

        $setting->update(['deposit_percent' => 50]);

        $this->assertSame(50.0, getSetting('deposit_percent'));
    }

    public function test_get_setting_uses_cache_without_extra_queries(): void
    {
        HotelSetting::create(['deposit_percent' => 25, 'hero_title' => 'Hotel', 'hero_description' => 'Mô tả']);

        $this->assertSame(25.0, getSetting('deposit_percent'));

        DB::enableQueryLog();
        DB::flushQueryLog();

        getSetting('deposit_percent');
        getSetting('deposit_percent');

        $settingQueries = collect(DB::getQueryLog())
            ->filter(fn (array $query) => str_contains($query['query'], 'hotel_settings')
                || str_contains($query['query'], 'information_schema')
                || str_contains($query['query'], 'sqlite_master'));

        $this->assertCount(0, $settingQueries);
    }
}

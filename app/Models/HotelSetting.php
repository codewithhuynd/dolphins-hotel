<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class HotelSetting extends Model
{
    public const DEFAULTS = [
        'deposit_percent' => 30,
        'hero_title' => 'Tìm khách sạn phù hợp cho bạn',
        'hero_description' => 'Đặt phòng nhanh chóng, dễ dàng và tiện lợi.',
        'hotline' => '+84 123 456 789',
        'email' => 'support@hotelbooking.com',
        'address' => 'TP. Hồ Chí Minh, Việt Nam',
        'working_hours' => 'Hỗ trợ khách hàng 24/7',
        'facebook_link' => '#',
        'google_map_link' => '#',
        'hotel_address' => '123 Nguyễn Huệ, Quận 1, TP.HCM',
        'google_map_embed' => null,
    ];

    public static function current(): self
    {
        return once(function () {
            try {
                return static::query()->firstOrCreate([], self::DEFAULTS);
            } catch (\Throwable $e) {
                return new static(self::DEFAULTS);
            }
        });
    }

    protected $fillable = [
        'deposit_percent',
        'hero_title',
        'hero_description',
        'hero_image',

        'hotline',
        'email',
        'address',
        'working_hours',

        'facebook_link',
        'google_map_link',

        'hotel_address',
        'google_map_embed',
    ];

    public static function extractMapEmbedUrl(?string $value): ?string
    {
        $value = trim((string) $value);

        if ($value === '') {
            return null;
        }

        if (preg_match('/src\s*=\s*["\']([^"\']+)["\']/i', $value, $match)) {
            $value = $match[1];
        }

        $url = html_entity_decode(trim($value));
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        $path = (string) parse_url($url, PHP_URL_PATH);

        $isGoogleMaps = parse_url($url, PHP_URL_SCHEME) === 'https'
            && (($host === 'www.google.com' || $host === 'google.com') && str_starts_with($path, '/maps/embed')
                || $host === 'maps.google.com');

        return $isGoogleMaps ? $url : null;
    }

    public function mapEmbedUrl(): ?string
    {
        return self::extractMapEmbedUrl($this->google_map_embed);
    }

    protected static function booted(): void
    {
        static::saved(function (HotelSetting $setting) {
            foreach (array_keys($setting->getAttributes()) as $key) {
                Cache::forget("hotel-setting:{$key}");
            }
        });
    }
}

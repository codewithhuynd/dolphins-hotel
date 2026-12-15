<?php

namespace App\Enums;

enum RoomStatus: string
{
    case Available = 'available';
    case Occupied = 'occupied';
    case Cleaning = 'cleaning';
    case Maintenance = 'maintenance';

    public function label(): string
    {
        return match ($this) {
            self::Available => 'Còn trống',
            self::Occupied => 'Có khách',
            self::Cleaning => 'Đang dọn',
            self::Maintenance => 'Bảo trì',
        };
    }

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}

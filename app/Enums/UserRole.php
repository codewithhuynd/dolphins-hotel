<?php

namespace App\Enums;

enum UserRole: string
{
    case Host = 'host';
    case Receptionist = 'receptionist';
    case Guest = 'guest';

    public function label(): string
    {
        return match ($this) {
            self::Host => 'Chủ khách sạn',
            self::Receptionist => 'Lễ tân',
            self::Guest => 'Khách hàng',
        };
    }

    public static function options(): array
    {
        return array_column(
            array_map(fn (self $role) => ['value' => $role->value, 'label' => $role->label()], self::cases()),
            'label',
            'value',
        );
    }

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    public static function staffValues(): array
    {
        return [self::Host->value, self::Receptionist->value];
    }

    public static function labelOf(?string $value): string
    {
        return self::tryFrom((string) $value)?->label() ?? 'Không xác định';
    }
}

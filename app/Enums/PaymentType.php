<?php

namespace App\Enums;

enum PaymentType: string
{
    case Deposit = 'deposit';
    case Final = 'final';

    public function label(): string
    {
        return match ($this) {
            self::Deposit => 'Đặt cọc',
            self::Final => 'Thanh toán cuối',
        };
    }

    public static function options(): array
    {
        return collect(self::cases())
            ->mapWithKeys(fn (self $type) => [$type->value => $type->label()])
            ->all();
    }
}

<?php

namespace App\Enums;

enum PaymentStatus: string
{
    case Unpaid = 'unpaid';
    case Pending = 'pending';
    case PendingCash = 'pending_cash';
    case CashOnArrival = 'cash_on_arrival';
    case Paid = 'paid';
    case Expired = 'expired';
    case Refunded = 'refunded';

    public function label(): string
    {
        return match ($this) {
            self::Unpaid => 'Chưa thanh toán',
            self::Pending => 'Chờ xác nhận',
            self::PendingCash => 'Chờ thanh toán tiền mặt',
            self::CashOnArrival => 'Thanh toán khi nhận phòng',
            self::Paid => 'Đã thanh toán',
            self::Expired => 'Hết hạn',
            self::Refunded => 'Đã hoàn tiền',
        };
    }

    public static function options(): array
    {
        return collect(self::cases())
            ->mapWithKeys(fn (self $status) => [$status->value => $status->label()])
            ->all();
    }

    public static function labelOf(?string $value): string
    {
        return self::tryFrom((string) $value)?->label() ?? 'Không xác định';
    }

    public static function awaitingProofValues(): array
    {
        return [self::Unpaid->value, self::Pending->value, self::PendingCash->value];
    }
}

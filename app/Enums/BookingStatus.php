<?php

namespace App\Enums;

enum BookingStatus: string
{
    case AwaitingDeposit = 'awaiting_deposit';
    case Confirmed = 'confirmed';
    case CheckedIn = 'checked_in';
    case Completed = 'completed';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::AwaitingDeposit => 'Chờ đặt cọc',
            self::Confirmed => 'Đã xác nhận',
            self::CheckedIn => 'Đang lưu trú',
            self::Completed => 'Hoàn tất',
            self::Cancelled => 'Đã hủy',
        };
    }

    public function guestHint(): string
    {
        return match ($this) {
            self::AwaitingDeposit => 'Phòng đang được giữ cho bạn. Vui lòng thanh toán tiền cọc qua VNPay trước hạn chót, quá hạn đơn sẽ tự hủy.',
            self::Confirmed => 'Đặt phòng đã được xác nhận. Hẹn gặp bạn vào ngày nhận phòng!',
            self::CheckedIn => 'Bạn đang lưu trú tại khách sạn. Chúc bạn có kỳ nghỉ vui vẻ!',
            self::Completed => 'Đơn đặt phòng đã hoàn tất. Cảm ơn bạn đã lưu trú!',
            self::Cancelled => 'Đơn đặt phòng đã bị hủy.',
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

    public static function cancellableValues(): array
    {
        return [self::AwaitingDeposit->value, self::Confirmed->value];
    }

    public static function occupyingValues(): array
    {
        return [self::Confirmed->value, self::CheckedIn->value, self::Completed->value];
    }

    public static function activeValues(): array
    {
        return [self::AwaitingDeposit->value, self::Confirmed->value, self::CheckedIn->value];
    }

    public static function reviewableValues(): array
    {
        return [self::Completed->value];
    }
}

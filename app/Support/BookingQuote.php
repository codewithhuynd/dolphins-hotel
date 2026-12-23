<?php

namespace App\Support;

use App\Models\Room;
use App\Models\RoomType;
use Illuminate\Support\Carbon;

final class BookingQuote
{
    private function __construct(
        public readonly int $nights,
        public readonly float $roomPrice,
        public readonly float $totalPrice,
        public readonly float $depositPercent,
        public readonly float $depositAmount,
    ) {}

    /**
     * Giá luôn lấy từ room_types.price trong CSDL (không tin giá gửi lên từ form).
     */
    public static function make(RoomType|Room $type, string $checkIn, string $checkOut): self
    {
        $type = $type instanceof Room ? $type->roomType : $type;
        $nights = (int) Carbon::parse($checkIn)->diffInDays(Carbon::parse($checkOut));

        $roomPrice = (float) RoomType::query()->whereKey($type->id)->value('price');
        $totalPrice = $roomPrice * $nights;

        $depositPercent = (float) getSetting('deposit_percent', 30);
        $depositAmount = round($totalPrice * $depositPercent / 100);

        return new self($nights, $roomPrice, $totalPrice, $depositPercent, $depositAmount);
    }

    public function remainingAmount(): float
    {
        return $this->totalPrice - $this->depositAmount;
    }
}

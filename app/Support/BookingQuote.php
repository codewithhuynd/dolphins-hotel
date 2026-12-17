<?php

namespace App\Support;

use App\Models\Room;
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

    public static function make(Room $room, string $checkIn, string $checkOut): self
    {
        $nights = (int) Carbon::parse($checkIn)->diffInDays(Carbon::parse($checkOut));

        $roomPrice = (float) $room->price;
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

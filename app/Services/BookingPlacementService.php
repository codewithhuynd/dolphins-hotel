<?php

namespace App\Services;

use App\Exceptions\RoomUnavailableException;
use App\Models\Booking;
use App\Models\Room;
use App\Support\BookingQuote;
use Illuminate\Support\Facades\DB;

class BookingPlacementService
{
    public function place(Room $room, array $data, array $attributes = [], ?callable $afterCreate = null): Booking
    {
        return DB::transaction(function () use ($room, $data, $attributes, $afterCreate) {
            $room = Room::query()->whereKey($room->id)->lockForUpdate()->firstOrFail();

            if ($reason = $room->unavailableReason($data['check_in_date'], $data['check_out_date'])) {
                throw new RoomUnavailableException($reason);
            }

            $quote = BookingQuote::make($room, $data['check_in_date'], $data['check_out_date']);

            $booking = Booking::create(array_merge([
                'booking_code' => Booking::generateCode(),
                'source' => Booking::SOURCE_ONLINE,
                'room_id' => $room->id,
                'check_in_date' => $data['check_in_date'],
                'check_out_date' => $data['check_out_date'],
                'guest_count' => $data['guest_count'],
                'contact_name' => $data['contact_name'],
                'contact_phone' => $data['contact_phone'],
                'contact_email' => $data['contact_email'] ?? null,
                'room_price' => $quote->roomPrice,
                'total_price' => $quote->totalPrice,
                'deposit_amount' => $quote->depositAmount,
                'note' => $data['note'] ?? null,
                'booked_at' => now(),
            ], $attributes));

            if ($afterCreate) {
                $afterCreate($booking);
            }

            return $booking;
        });
    }
}

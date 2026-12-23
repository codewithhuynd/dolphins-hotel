<?php

namespace App\Services;

use App\Exceptions\RoomUnavailableException;
use App\Models\Booking;
use App\Models\Room;
use App\Models\RoomType;
use App\Support\BookingQuote;
use Illuminate\Support\Facades\DB;

class BookingPlacementService
{
    /**
     * Tạo đơn theo LOẠI PHÒNG (chưa xếp phòng cụ thể). Khóa dòng room_types để hai yêu cầu
     * đặt chỗ cuối cùng cùng lúc không thể cùng thành công.
     */
    public function placeForType(RoomType $roomType, array $data, array $attributes = [], ?callable $afterCreate = null): Booking
    {
        return DB::transaction(function () use ($roomType, $data, $attributes, $afterCreate) {
            $roomType = RoomType::query()->whereKey($roomType->id)->lockForUpdate()->firstOrFail();

            if ($reason = $roomType->unavailableReason($data['check_in_date'], $data['check_out_date'], (int) $data['guest_count'])) {
                throw new RoomUnavailableException($reason);
            }

            return $this->create($roomType, null, $data, $attributes, $afterCreate);
        });
    }

    /**
     * Tạo đơn đã xếp sẵn một phòng cụ thể (đặt tại quầy).
     */
    public function placeInRoom(Room $room, array $data, array $attributes = [], ?callable $afterCreate = null): Booking
    {
        return DB::transaction(function () use ($room, $data, $attributes, $afterCreate) {
            $roomType = RoomType::query()->whereKey($room->room_type_id)->lockForUpdate()->firstOrFail();
            $room = Room::query()->whereKey($room->id)->lockForUpdate()->firstOrFail();

            if ($reason = $roomType->unavailableReason($data['check_in_date'], $data['check_out_date'], (int) $data['guest_count'])) {
                throw new RoomUnavailableException($reason);
            }

            if ($reason = $room->unavailableReason($data['check_in_date'], $data['check_out_date'])) {
                throw new RoomUnavailableException($reason);
            }

            return $this->create($roomType, $room, $data, $attributes, $afterCreate);
        });
    }

    private function create(RoomType $roomType, ?Room $room, array $data, array $attributes, ?callable $afterCreate): Booking
    {
        $quote = BookingQuote::make($roomType, $data['check_in_date'], $data['check_out_date']);

        $booking = Booking::create(array_merge([
            'booking_code' => Booking::generateCode(),
            'source' => Booking::SOURCE_ONLINE,
            'room_type_id' => $roomType->id,
            'room_id' => $room?->id,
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
    }
}

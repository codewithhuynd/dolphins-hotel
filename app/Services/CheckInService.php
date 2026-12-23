<?php

namespace App\Services;

use App\Enums\BookingStatus;
use App\Enums\RoomStatus;
use App\Exceptions\CheckInRejectedException;
use App\Models\Booking;
use App\Models\Room;
use App\Models\RoomStatusLog;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class CheckInService
{
    public function checkIn(Booking $booking, array $guest, User $staff): Booking
    {
        return DB::transaction(function () use ($booking, $guest, $staff) {
            $booking = Booking::query()->whereKey($booking->id)->lockForUpdate()->firstOrFail();
            Room::query()->whereKey($booking->room_id)->lockForUpdate()->first();

            if ($problems = $booking->checkInProblems()) {
                throw new CheckInRejectedException($problems[0][1]);
            }

            $booking->stayGuests()->create([
                'full_name' => $guest['full_name'],
                'date_of_birth' => $guest['date_of_birth'],
                'document_type' => $guest['document_type'],
                'document_number' => $guest['document_number'],
                'document_last4' => substr($guest['document_number'], -4),
                'nationality' => $guest['nationality'],
                'phone' => $guest['phone'] ?? null,
                'email' => $guest['email'] ?? null,
                'is_primary' => true,
                'recorded_by_user_id' => $staff->id,
            ]);

            foreach ($guest['companions'] ?? [] as $person) {
                $booking->stayGuests()->create([
                    'full_name' => $person['full_name'],
                    'date_of_birth' => $person['date_of_birth'],
                    'document_type' => $person['document_type'] ?? null,
                    'document_number' => $person['document_number'] ?? null,
                    'document_last4' => filled($person['document_number'] ?? null) ? substr($person['document_number'], -4) : null,
                    'nationality' => $person['nationality'],
                    'is_primary' => false,
                    'recorded_by_user_id' => $staff->id,
                ]);
            }

            $booking->update([
                'status' => BookingStatus::CheckedIn->value,
                'checked_in_at' => now(),
                'checked_in_by_user_id' => $staff->id,
            ]);

            $booking->room->changeStatus(RoomStatus::Occupied, ['source' => RoomStatusLog::SOURCE_CHECK_IN, 'booking_id' => $booking->id]);

            return $booking;
        });
    }
}

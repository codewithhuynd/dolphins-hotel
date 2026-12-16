<?php

namespace App\Services;

use App\Exceptions\RoomAssignmentRejectedException;
use App\Models\Booking;
use App\Models\Room;
use App\Models\RoomAssignment;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class RoomAssignmentService
{
    public function candidates(Booking $booking): Collection
    {
        return Room::query()->orderBy('room_code')->get()
            ->map(fn (Room $room) => ['room' => $room, 'problem' => $booking->roomAssignmentProblem($room)])
            ->sortBy(fn (array $candidate) => [$candidate['problem'] !== null, $candidate['room']->room_code])
            ->values();
    }

    public function assign(Booking $booking, int $roomId, User $staff, ?string $note = null): RoomAssignment
    {
        return DB::transaction(function () use ($booking, $roomId, $staff, $note) {
            $booking = Booking::query()->whereKey($booking->id)->lockForUpdate()->firstOrFail();

            if ($reason = $booking->assignmentBlockReason()) {
                throw new RoomAssignmentRejectedException($reason);
            }

            $room = Room::query()->whereKey($roomId)->lockForUpdate()->first();

            if (! $room) {
                throw new RoomAssignmentRejectedException('Phòng được chọn không tồn tại. Vui lòng chọn phòng khác.');
            }

            if ($booking->assigned_at && $booking->room_id === $room->id) {
                throw new RoomAssignmentRejectedException('Đặt phòng '.$booking->booking_code.' đã được phân vào phòng '.$room->room_code.'. Chọn phòng khác nếu muốn đổi phòng.');
            }

            if ($problem = $booking->roomAssignmentProblem($room)) {
                throw new RoomAssignmentRejectedException($problem);
            }

            $fromRoomId = $booking->room_id;

            $booking->update([
                'room_id' => $room->id,
                'assigned_at' => now(),
                'assigned_by_user_id' => $staff->id,
            ]);

            return RoomAssignment::create([
                'booking_id' => $booking->id,
                'from_room_id' => $fromRoomId,
                'room_id' => $room->id,
                'note' => $note,
                'assigned_by_user_id' => $staff->id,
                'assigned_at' => $booking->assigned_at,
            ]);
        });
    }
}

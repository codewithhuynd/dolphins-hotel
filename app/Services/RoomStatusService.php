<?php

namespace App\Services;

use App\Exceptions\RoomStatusRejectedException;
use App\Models\Room;
use App\Models\RoomStatusLog;
use Illuminate\Support\Facades\DB;

class RoomStatusService
{
    public function change(Room $room, string $status, ?string $note = null, string $source = RoomStatusLog::SOURCE_MANUAL): Room
    {
        return DB::transaction(function () use ($room, $status, $note, $source) {
            $room = Room::query()->whereKey($room->id)->lockForUpdate()->firstOrFail();

            if ($problem = $room->statusChangeProblem($status)) {
                throw new RoomStatusRejectedException($problem);
            }

            $room->changeStatus($status, ['source' => $source, 'note' => $note]);

            return $room;
        });
    }
}

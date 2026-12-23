<?php

namespace App\Services;

use App\Enums\BookingStatus;
use App\Enums\RoomStatus;
use App\Exceptions\RoomAssignmentRejectedException;
use App\Models\Booking;
use App\Models\Room;
use App\Models\RoomAssignment;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class RoomAssignmentService
{
    /**
     * Các phòng cùng loại khách đã đặt, kèm kết luận QĐ10 và khách trước / khách sau của từng phòng.
     * Phòng phù hợp xếp lên đầu.
     */
    public function candidates(Booking $booking): Collection
    {
        $checkIn = $booking->check_in_date->toDateString();
        $checkOut = $booking->check_out_date->toDateString();

        return Room::query()
            ->where('room_type_id', $booking->room_type_id)
            ->with('roomType')
            ->orderBy('floor')
            ->orderBy('room_code')
            ->get()
            ->map(function (Room $room) use ($booking, $checkIn, $checkOut) {
                $isCurrent = $booking->assigned_at && (int) $booking->room_id === $room->id;

                return [
                    'room' => $room,
                    'problem' => $isCurrent ? null : $booking->roomAssignmentProblem($room),
                    'is_current' => $isCurrent,
                    'previous' => $room->previousBookingBefore($checkIn, $booking->id),
                    'next' => $room->nextBookingAfter($checkOut, $booking->id),
                ];
            })
            ->sortBy(fn (array $candidate) => [
                $candidate['problem'] !== null || $candidate['is_current'],
                $candidate['room']->floor,
                $candidate['room']->room_code,
            ])
            ->values();
    }

    public function assign(Booking $booking, int $roomId, User $staff, ?string $note = null, ?string $reason = null): RoomAssignment
    {
        return DB::transaction(function () use ($booking, $roomId, $staff, $note, $reason) {
            $booking = Booking::query()->whereKey($booking->id)->lockForUpdate()->firstOrFail();

            if ($blocked = $booking->assignmentBlockReason()) {
                throw new RoomAssignmentRejectedException($blocked);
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

            $isReassign = $booking->assigned_at && $booking->room_id;

            if ($isReassign && blank($reason)) {
                throw new RoomAssignmentRejectedException('Đặt phòng '.$booking->booking_code.' đã được xếp phòng '.$booking->room?->room_code
                    .'. Vui lòng nhập lý do xếp lại phòng.');
            }

            return $this->record($booking, $room, $staff, $isReassign ? RoomAssignment::ACTION_REASSIGN : RoomAssignment::ACTION_ASSIGN, $reason, $note);
        });
    }

    /**
     * Gợi ý dồn phòng: loại phòng vẫn còn chỗ theo QĐ03 nhưng không phòng nào trống liền suốt thời gian lưu trú.
     * Tìm một phòng chỉ vướng đúng một đơn đã xác nhận (chưa nhận phòng) mà đơn đó chuyển được sang phòng khác cùng loại.
     *
     * @return array{move: Booking, from: Room, to: Room}|null
     */
    public function consolidationSuggestion(Booking $booking): ?array
    {
        if ($booking->assignmentBlockReason() || ! $booking->roomType) {
            return null;
        }

        $checkIn = $booking->check_in_date->toDateString();
        $checkOut = $booking->check_out_date->toDateString();

        if ($booking->roomType->availableCount($checkIn, $checkOut, $booking->id) <= 0) {
            return null;
        }

        $rooms = Room::query()
            ->where('room_type_id', $booking->room_type_id)
            ->where('status', '!=', RoomStatus::Maintenance->value)
            ->orderBy('floor')
            ->orderBy('room_code')
            ->get();

        foreach ($rooms as $target) {
            if ($target->status === RoomStatus::Occupied->value && ! $booking->check_in_date->isFuture()) {
                continue;
            }

            $conflicts = $target->bookings()->overlapping($checkIn, $checkOut)->whereKeyNot($booking->id)->get();

            if ($conflicts->count() !== 1 || $conflicts->first()->status !== BookingStatus::Confirmed->value) {
                continue;
            }

            $move = $conflicts->first();

            foreach ($rooms as $destination) {
                if ($destination->id !== $target->id && $move->roomAssignmentProblem($destination) === null) {
                    return ['move' => $move, 'from' => $target, 'to' => $destination];
                }
            }
        }

        return null;
    }

    /**
     * Áp dụng gợi ý dồn phòng trong một giao dịch: chuyển đơn đang vướng sang phòng khác, rồi xếp đơn hiện tại vào phòng vừa trống.
     *
     * @return array{moved: RoomAssignment, assigned: RoomAssignment}
     */
    public function applyConsolidation(Booking $booking, int $moveBookingId, int $fromRoomId, int $toRoomId, User $staff): array
    {
        return DB::transaction(function () use ($booking, $moveBookingId, $fromRoomId, $toRoomId, $staff) {
            $ids = collect([$booking->id, $moveBookingId])->sort()->values();
            $locked = Booking::query()->whereKey($ids)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $booking = $locked->get($booking->id);
            $move = $locked->get($moveBookingId);

            if (! $booking || ! $move || $booking->id === $move->id) {
                throw new RoomAssignmentRejectedException('Gợi ý dồn phòng không còn hợp lệ. Vui lòng tải lại trang.');
            }

            if ($blocked = $booking->assignmentBlockReason()) {
                throw new RoomAssignmentRejectedException($blocked);
            }

            $rooms = Room::query()->whereKey([$fromRoomId, $toRoomId])->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $target = $rooms->get($fromRoomId);
            $destination = $rooms->get($toRoomId);

            if (! $target || ! $destination || (int) $move->room_id !== $target->id || $move->status !== BookingStatus::Confirmed->value) {
                throw new RoomAssignmentRejectedException('Gợi ý dồn phòng không còn hợp lệ (dữ liệu đặt phòng đã thay đổi). Vui lòng tải lại trang.');
            }

            if ($problem = $move->roomAssignmentProblem($destination)) {
                throw new RoomAssignmentRejectedException('Không dồn được đặt phòng '.$move->booking_code.': '.$problem);
            }

            $moved = $this->record($move, $destination, $staff, RoomAssignment::ACTION_REASSIGN,
                'Dồn phòng: chuyển từ phòng '.$target->room_code.' sang '.$destination->room_code
                .' để xếp liền mạch cho đặt phòng '.$booking->booking_code.'.');

            if ($problem = $booking->roomAssignmentProblem($target)) {
                throw new RoomAssignmentRejectedException($problem);
            }

            $isReassign = $booking->assigned_at && $booking->room_id;
            $assigned = $this->record($booking, $target, $staff,
                $isReassign ? RoomAssignment::ACTION_REASSIGN : RoomAssignment::ACTION_ASSIGN,
                $isReassign ? 'Dồn phòng theo gợi ý của hệ thống.' : null);

            return ['moved' => $moved, 'assigned' => $assigned];
        });
    }

    private function record(Booking $booking, Room $room, User $staff, string $action, ?string $reason = null, ?string $note = null): RoomAssignment
    {
        $fromRoomId = $booking->assigned_at ? $booking->room_id : null;

        $booking->update([
            'room_id' => $room->id,
            'assigned_at' => now(),
            'assigned_by_user_id' => $staff->id,
        ]);

        return RoomAssignment::create([
            'booking_id' => $booking->id,
            'from_room_id' => $fromRoomId,
            'room_id' => $room->id,
            'action' => $action,
            'reason' => filled($reason) ? $reason : null,
            'note' => filled($note) ? $note : null,
            'assigned_by_user_id' => $staff->id,
            'assigned_at' => $booking->assigned_at,
        ]);
    }
}

<?php

namespace App\Services;

use App\Enums\BookingStatus;
use App\Enums\RoomStatus;
use App\Exceptions\RoomTransferRejectedException;
use App\Models\Booking;
use App\Models\Room;
use App\Models\RoomAssignment;
use App\Models\RoomStatusLog;
use App\Models\RoomType;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * UC12 - Đổi phòng cho khách đang lưu trú (QĐ13).
 */
class RoomTransferService
{
    /** Số đêm còn lại tính từ hôm nay tới ngày trả phòng. */
    public function remainingNights(Booking $booking): int
    {
        $from = $booking->check_in_date->gt(today()) ? $booking->check_in_date : today();

        return max((int) $from->diffInDays($booking->check_out_date, false), 0);
    }

    /**
     * Chênh lệch tiền phòng: lỗi khách sạn giữ nguyên giá; khách yêu cầu đổi sang loại khác
     * thì cộng (số đêm còn lại × (giá loại mới - giá phòng đã chốt)), có thể âm.
     */
    public function priceDifference(Booking $booking, Room $room, string $cause): float
    {
        if ($cause !== RoomAssignment::CAUSE_GUEST_REQUEST || (int) $room->room_type_id === (int) $booking->room_type_id) {
            return 0.0;
        }

        return round($this->remainingNights($booking) * ((float) $room->roomType?->price - (float) $booking->room_price), 2);
    }

    /**
     * Phòng có đổi sang được không (null = phù hợp).
     */
    public function problem(Booking $booking, Room $room): ?string
    {
        if ($booking->status !== BookingStatus::CheckedIn->value) {
            return 'Chỉ đổi phòng cho khách đang lưu trú. Đặt phòng '.$booking->booking_code.' đang ở trạng thái "'.$booking->displayStatusLabel().'".';
        }

        $code = 'Phòng '.$room->room_code;

        if ((int) $booking->room_id === $room->id) {
            return 'Khách đang ở '.mb_strtolower($code).'. Vui lòng chọn phòng khác.';
        }

        if ((int) $room->capacity < (int) $booking->guest_count) {
            return $code.' ('.$room->room_name.') chỉ chứa tối đa '.$room->capacity.' khách, không đủ cho '.$booking->guest_count.' khách.';
        }

        if ($room->status === RoomStatus::Maintenance->value) {
            return $code.' đang bảo trì.';
        }

        if ($room->status !== RoomStatus::Available->value) {
            return $code.' đang ở trạng thái "'.$room->statusLabel().'", chưa sẵn sàng đón khách.';
        }

        $from = today()->toDateString();
        $to = $booking->check_out_date->toDateString();

        $conflict = $room->bookings()->overlapping($from, $to)->whereKeyNot($booking->id)->orderBy('check_in_date')->first();

        if ($conflict) {
            return $code.' đã xếp cho đặt phòng '.$conflict->booking_code.' ('.$conflict->check_in_date->format('d/m')
                .' - '.$conflict->check_out_date->format('d/m').'), trùng thời gian còn lại của khách.';
        }

        if ((int) $room->room_type_id !== (int) $booking->room_type_id) {
            $type = $room->roomType;

            if (! $type || $type->availableCount($from, $to, $booking->id) <= 0) {
                return 'Loại '.$room->room_name.' không còn chỗ trong thời gian còn lại (các đặt phòng đã nhận đủ số phòng của loại).';
            }
        }

        return null;
    }

    /**
     * Phòng ứng viên: cùng loại trước, sau đó các loại khác đủ sức chứa.
     */
    public function candidates(Booking $booking, string $cause = RoomAssignment::CAUSE_HOTEL_FAULT): Collection
    {
        return Room::query()
            ->with('roomType')
            ->whereKeyNot($booking->room_id)
            ->get()
            ->filter(fn (Room $room) => (int) $room->capacity >= (int) $booking->guest_count)
            ->map(fn (Room $room) => [
                'room' => $room,
                'same_type' => (int) $room->room_type_id === (int) $booking->room_type_id,
                'problem' => $this->problem($booking, $room),
                'price_difference' => $this->priceDifference($booking, $room, RoomAssignment::CAUSE_GUEST_REQUEST),
            ])
            ->sortBy(fn (array $candidate) => [
                ! $candidate['same_type'],
                $candidate['problem'] !== null,
                $candidate['room']->floor,
                $candidate['room']->room_code,
            ])
            ->values();
    }

    /**
     * @return array{assignment: RoomAssignment, warning: ?string}
     */
    public function transfer(Booking $booking, Room $new, string $cause, string $reason, string $oldRoomStatus, User $staff): array
    {
        if (! array_key_exists($cause, RoomAssignment::causeOptions())) {
            throw new RoomTransferRejectedException('Nguyên nhân đổi phòng chỉ có thể là Lỗi khách sạn hoặc Khách yêu cầu.');
        }

        if (trim($reason) === '') {
            throw new RoomTransferRejectedException('Vui lòng nhập lý do đổi phòng.');
        }

        if (! in_array($oldRoomStatus, [RoomStatus::Maintenance->value, RoomStatus::Cleaning->value], true)) {
            throw new RoomTransferRejectedException('Phòng cũ chỉ có thể chuyển sang Bảo trì hoặc Đang dọn.');
        }

        return DB::transaction(function () use ($booking, $new, $cause, $reason, $oldRoomStatus, $staff) {
            $booking = Booking::query()->whereKey($booking->id)->lockForUpdate()->firstOrFail();

            $rooms = Room::query()->whereKey(array_filter([$booking->room_id, $new->id]))->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $old = $rooms->get($booking->room_id);
            $new = $rooms->get($new->id);

            if (! $new) {
                throw new RoomTransferRejectedException('Phòng được chọn không tồn tại. Vui lòng chọn phòng khác.');
            }

            if ((int) $new->room_type_id !== (int) $booking->room_type_id) {
                RoomType::query()->whereKey($new->room_type_id)->lockForUpdate()->first();
            }

            if ($problem = $this->problem($booking, $new)) {
                throw new RoomTransferRejectedException($problem);
            }

            $difference = $this->priceDifference($booking, $new, $cause);

            $booking->update([
                'room_id' => $new->id,
                'room_type_id' => $new->room_type_id,
                'total_price' => round((float) $booking->total_price + $difference, 2),
            ]);

            $note = 'Đổi phòng cho đặt phòng '.$booking->booking_code.': '.$reason;

            $new->changeStatus(RoomStatus::Occupied, ['source' => RoomStatusLog::SOURCE_TRANSFER, 'booking_id' => $booking->id, 'note' => $note]);

            if ($old && $old->status !== $oldRoomStatus) {
                $old->changeStatus($oldRoomStatus, ['source' => RoomStatusLog::SOURCE_TRANSFER, 'booking_id' => $booking->id, 'note' => $note]);
            }

            $assignment = RoomAssignment::create([
                'booking_id' => $booking->id,
                'from_room_id' => $old?->id,
                'room_id' => $new->id,
                'action' => RoomAssignment::ACTION_TRANSFER,
                'cause' => $cause,
                'reason' => trim($reason),
                'price_difference' => $difference,
                'assigned_by_user_id' => $staff->id,
                'assigned_at' => now(),
            ]);

            $warning = null;

            if ($old && $oldRoomStatus === RoomStatus::Maintenance->value && ($upcoming = $old->upcomingBookings())->isNotEmpty()) {
                $warning = 'Phòng '.$old->room_code.' chuyển sang bảo trì nhưng còn '.$upcoming->count().' đặt phòng sắp tới đã xếp vào phòng này ('
                    .$upcoming->pluck('booking_code')->implode(', ').'). Vui lòng xếp lại phòng khác cho các đặt phòng này.';
            }

            return ['assignment' => $assignment, 'warning' => $warning];
        });
    }
}

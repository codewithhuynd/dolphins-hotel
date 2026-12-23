<?php

namespace App\Http\Controllers\Host;

use App\Enums\BookingStatus;
use App\Exceptions\RoomTransferRejectedException;
use App\Http\Controllers\Controller;
use App\Http\Requests\RoomTransferRequest;
use App\Models\Booking;
use App\Models\Room;
use App\Models\RoomAssignment;
use App\Services\RoomTransferService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

class RoomTransferController extends Controller
{
    public function create(Booking $booking, RoomTransferService $transfers)
    {
        if ($booking->status !== BookingStatus::CheckedIn->value) {
            return redirect()->route('host.bookings.show', $booking)
                ->with('error', 'Chỉ đổi phòng cho khách đang lưu trú. Đặt phòng '.$booking->booking_code.' đang ở trạng thái "'.$booking->displayStatusLabel().'".');
        }

        $booking->load(['room.roomType', 'roomType', 'user']);

        $candidates = $transfers->candidates($booking);

        return view('host.room-transfers.create', [
            'booking' => $booking,
            'candidates' => $candidates,
            'remainingNights' => $transfers->remainingNights($booking),
            'causeOptions' => RoomAssignment::causeOptions(),
            'hasSuitable' => $candidates->contains(fn (array $candidate) => $candidate['problem'] === null),
        ]);
    }

    public function store(RoomTransferRequest $request, Booking $booking, RoomTransferService $transfers)
    {
        $validated = $request->validated();
        $fromRoom = $booking->room;
        $room = Room::find($validated['room_id']);

        if (! $room) {
            return back()->withInput()->withErrors(['room_id' => 'Phòng được chọn không tồn tại. Vui lòng chọn phòng khác.']);
        }

        try {
            ['assignment' => $assignment, 'warning' => $warning] = $transfers->transfer(
                $booking, $room, $validated['cause'], $validated['reason'], $validated['old_room_status'], Auth::user());
        } catch (RoomTransferRejectedException $exception) {
            return back()->withInput()->withErrors(['room_id' => $exception->getMessage()]);
        } catch (\Throwable $exception) {
            Log::error('Đổi phòng thất bại.', ['booking_id' => $booking->id, 'staff_id' => Auth::id(), 'exception' => $exception]);

            return back()->withInput()->withErrors(['room_id' => 'Đổi phòng thất bại do lỗi hệ thống. Phòng và đặt phòng chưa thay đổi, vui lòng thử lại.']);
        }

        $booking->refresh();
        $difference = (float) $assignment->price_difference;

        notifyUser($booking->user_id, 'Bạn đã được đổi phòng', 'Đặt phòng #'.$booking->booking_code.' đã chuyển từ phòng '.$fromRoom?->room_code
            .' sang phòng '.$room->room_code.' ('.$room->room_name.', tầng '.$room->floor.').'
            .($difference != 0 ? ' Tiền phòng '.($difference > 0 ? 'tăng ' : 'giảm ').number_format(abs($difference), 0, ',', '.').' VND.' : ''), 'info', [
                'booking_id' => $booking->id,
                'booking_code' => $booking->booking_code,
                'url' => route('guest.bookings.show', $booking),
            ]);

        $redirect = redirect()->route('host.stays.show', $booking)
            ->with('success', 'Đã đổi phòng '.$fromRoom?->room_code.' → '.$room->room_code.' cho đặt phòng '.$booking->booking_code
                .($difference != 0 ? ' (chênh lệch '.($difference > 0 ? '+' : '-').number_format(abs($difference), 0, ',', '.').' VND)' : '').'.')
            ->with('transfer_slip', route('host.room-transfers.slip', $assignment));

        return $warning ? $redirect->with('warning', $warning) : $redirect;
    }

    public function slip(RoomAssignment $assignment)
    {
        abort_unless($assignment->action === RoomAssignment::ACTION_TRANSFER, 404);

        $assignment->load(['booking.user', 'booking.roomType', 'room.roomType', 'fromRoom.roomType', 'assignedBy']);

        return view('host.room-transfers.slip', ['assignment' => $assignment, 'booking' => $assignment->booking]);
    }
}

<?php

namespace App\Http\Controllers\Host;

use App\Enums\BookingStatus;
use App\Enums\RoomStatus;
use App\Exceptions\RoomStatusRejectedException;
use App\Http\Controllers\Controller;
use App\Http\Requests\RoomRequest;
use App\Models\Room;
use App\Models\RoomStatusLog;
use App\Services\RoomStatusService;
use Illuminate\Support\Facades\DB;

class RoomController extends Controller
{
    public function index()
    {
        $rooms = Room::latest()->get();

        return view('host.rooms.index', compact('rooms'));
    }

    public function create()
    {
        return view('host.rooms.create');
    }

    public function store(RoomRequest $request)
    {
        Room::create($request->validated());

        return redirect()->route('host.rooms.index')
            ->with('success', 'Đã thêm phòng mới.');
    }

    public function edit(Room $room)
    {
        return view('host.rooms.edit', compact('room'));
    }

    public function update(RoomRequest $request, Room $room)
    {
        $validated = $request->validated();
        $newStatus = $validated['status'];
        unset($validated['status']);

        if ($newStatus !== $room->status) {
            if ($problem = $room->statusChangeProblem($newStatus)) {
                return back()->withInput()->withErrors(['status' => $problem]);
            }
        }

        if ((int) $validated['capacity'] < $room->capacity) {
            $tooBig = $room->bookings()
                ->whereIn('status', BookingStatus::activeValues())
                ->where('guest_count', '>', (int) $validated['capacity'])
                ->orderBy('check_in_date')
                ->first();

            if ($tooBig) {
                return back()->withInput()->withErrors(['capacity' => 'Không thể giảm sức chứa xuống '.$validated['capacity']
                    .' khách: đặt phòng '.$tooBig->booking_code.' ('.$tooBig->check_in_date->format('d/m/Y').') có '
                    .$tooBig->guest_count.' khách. Vui lòng đổi phòng cho đặt phòng đó trước.']);
            }
        }

        DB::transaction(function () use ($room, $validated, $newStatus) {
            $room->update($validated);

            if ($newStatus !== $room->status) {
                $room->changeStatus($newStatus, ['source' => RoomStatusLog::SOURCE_ROOM_EDIT]);
            }
        });

        return redirect()->route('host.rooms.index')
            ->with('success', 'Đã cập nhật thông tin phòng.');
    }

    public function markAvailable(Room $room, RoomStatusService $statuses)
    {
        if (! in_array($room->status, [RoomStatus::Cleaning->value, RoomStatus::Maintenance->value], true)) {
            return back()->with('error', 'Chỉ có thể mở phòng đang dọn hoặc bảo trì.');
        }

        try {
            $statuses->change($room, RoomStatus::Available->value, 'Đánh dấu sẵn sàng');
        } catch (RoomStatusRejectedException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return redirect()->route('host.rooms.index')->with('success', 'Phòng đã sẵn sàng phục vụ.');
    }

    public function destroy(Room $room)
    {
        $hasActiveBookings = $room->bookings()
            ->whereIn('status', BookingStatus::activeValues())
            ->exists();

        if ($hasActiveBookings) {
            return back()->withErrors('Không thể xóa phòng vì đang có đặt phòng chưa hoàn tất.');
        }

        $room->delete();

        return redirect()->route('host.rooms.index')
            ->with('success', 'Đã xoá phòng.');
    }
}

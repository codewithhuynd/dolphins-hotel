<?php

namespace App\Http\Controllers\Host;

use App\Enums\BookingStatus;
use App\Enums\RoomStatus;
use App\Exceptions\RoomStatusRejectedException;
use App\Http\Controllers\Controller;
use App\Http\Requests\RoomRequest;
use App\Models\Room;
use App\Models\RoomStatusLog;
use App\Models\RoomType;
use App\Services\RoomStatusService;
use Illuminate\Support\Facades\DB;

class RoomController extends Controller
{
    public function index()
    {
        $rooms = Room::query()->with('roomType')->orderBy('floor')->orderBy('room_code')->get();

        return view('host.rooms.index', [
            'rooms' => $rooms,
            'floors' => $rooms->groupBy('floor'),
            'roomTypeCount' => RoomType::count(),
        ]);
    }

    public function create()
    {
        if (! RoomType::exists()) {
            return redirect()->route('host.room-types.create')->with('error', 'Vui lòng tạo loại phòng trước khi thêm phòng.');
        }

        return view('host.rooms.create', ['roomTypes' => RoomType::orderBy('price')->get()]);
    }

    public function store(RoomRequest $request)
    {
        Room::create($request->validated());

        return redirect()->route('host.rooms.index')
            ->with('success', 'Đã thêm phòng mới.');
    }

    public function edit(Room $room)
    {
        return view('host.rooms.edit', [
            'room' => $room->load('roomType'),
            'roomTypes' => RoomType::orderBy('price')->get(),
        ]);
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

        if ((int) $validated['room_type_id'] !== (int) $room->room_type_id) {
            $assigned = $room->bookings()
                ->whereIn('status', BookingStatus::activeValues())
                ->orderBy('check_in_date')
                ->first();

            if ($assigned) {
                return back()->withInput()->withErrors(['room_type_id' => 'Không thể đổi loại phòng: phòng đang được xếp cho đặt phòng '
                    .$assigned->booking_code.' ('.$assigned->check_in_date->format('d/m/Y').'). Vui lòng xếp đơn đó sang phòng khác trước.']);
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

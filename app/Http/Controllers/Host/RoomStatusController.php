<?php

namespace App\Http\Controllers\Host;

use App\Enums\BookingStatus;
use App\Enums\RoomStatus;
use App\Exceptions\RoomStatusRejectedException;
use App\Http\Controllers\Controller;
use App\Models\Room;
use App\Services\RoomStatusService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;

class RoomStatusController extends Controller
{
    public function index(Request $request)
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(RoomStatus::values())],
        ]);

        $keyword = trim((string) ($filters['q'] ?? ''));

        if ($keyword !== '' && $exact = Room::where('room_code', $keyword)->first()) {
            return redirect()->route('host.room-status.show', $exact);
        }

        $rooms = Room::query()
            ->with(['roomType', 'statusChangedBy', 'bookings' => fn ($query) => $query
                ->whereIn('status', [BookingStatus::CheckedIn->value, BookingStatus::Confirmed->value, BookingStatus::AwaitingDeposit->value, BookingStatus::Pending->value])
                ->whereDate('check_out_date', '>=', today())
                ->orderBy('check_in_date')
                ->with('user')])
            ->when($keyword !== '', fn (Builder $query) => $query->where(fn (Builder $query) => $query
                ->where('room_code', 'like', '%'.$keyword.'%')
                ->orWhereHas('roomType', fn (Builder $type) => $type->where('name', 'like', '%'.$keyword.'%'))))
            ->when($filters['status'] ?? null, fn (Builder $query, string $status) => $query->where('status', $status))
            ->orderBy('room_code')
            ->get();

        $counts = Room::query()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

        $notFoundMessage = $rooms->isEmpty() && $keyword !== ''
            ? 'Không tìm thấy phòng có mã hoặc tên "'.$keyword.'". Phòng không tồn tại.'
            : null;

        return view('host.room-status.index', compact('rooms', 'counts', 'notFoundMessage'));
    }

    public function show(Room $room)
    {
        $room->load(['statusChangedBy', 'statusLogs' => fn ($query) => $query->with(['changedBy', 'booking'])->limit(20)]);

        $options = collect(RoomStatus::cases())->map(fn (RoomStatus $status) => [
            'value' => $status->value,
            'label' => $status->label(),
            'current' => $status->value === $room->status,
            'problem' => $status->value === $room->status ? null : $room->statusChangeProblem($status->value),
        ]);

        return view('host.room-status.show', [
            'room' => $room,
            'options' => $options,
            'currentStay' => $room->currentStay()?->load('user'),
            'upcoming' => $room->upcomingBookings()->load('user'),
        ]);
    }

    public function update(Request $request, Room $room, RoomStatusService $statuses)
    {
        $validated = $request->validate([
            'status' => ['required', Rule::in(RoomStatus::values())],
            'note' => ['nullable', 'string', 'max:255'],
        ], [
            'status.required' => 'Vui lòng chọn trạng thái mới cho phòng.',
            'status.in' => 'Trạng thái mới không hợp lệ. Vui lòng chọn lại: Còn trống, Có khách, Đang dọn hoặc Bảo trì.',
            'note.max' => 'Ghi chú không được vượt quá 255 ký tự.',
        ]);

        $from = $room->statusLabel();

        try {
            $room = $statuses->change($room, $validated['status'], $validated['note'] ?? null);
        } catch (RoomStatusRejectedException $exception) {
            return back()->withInput()->withErrors(['status' => $exception->getMessage()]);
        } catch (\Throwable $exception) {
            Log::error('Cập nhật trạng thái phòng thất bại.', ['room_id' => $room->id, 'staff_id' => Auth::id(), 'exception' => $exception]);

            return back()->withInput()->withErrors(['status' => 'Cập nhật trạng thái phòng thất bại do lỗi hệ thống. Phòng vẫn giữ trạng thái "'.$from.'", vui lòng thử lại.']);
        }

        return redirect()->route('host.room-status.show', $room)
            ->with('success', 'Đã cập nhật phòng '.$room->room_code.': "'.$from.'" → "'.$room->statusLabel().'" lúc '
                .$room->status_changed_at->format('H:i d/m/Y').' bởi '.Auth::user()->full_name.'.');
    }
}

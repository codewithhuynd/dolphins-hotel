<?php

namespace App\Http\Controllers\Host;

use App\Enums\BookingStatus;
use App\Exceptions\RoomAssignmentRejectedException;
use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Services\RoomAssignmentService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

class RoomAssignmentController extends Controller
{
    private const ASSIGNABLE = [BookingStatus::Confirmed->value];

    public function index(Request $request)
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'state' => ['nullable', 'in:pending,assigned'],
        ]);

        $keyword = trim((string) ($filters['q'] ?? ''));
        $state = $filters['state'] ?? 'pending';

        if (preg_match('/^BK-[A-Z0-9]{4,}$/i', $keyword)) {
            if ($exact = Booking::where('booking_code', strtoupper($keyword))->first()) {
                return redirect()->route('host.room-assignments.show', $exact);
            }
        }

        $base = fn () => Booking::query()
            ->whereIn('status', self::ASSIGNABLE)
            ->whereDate('check_out_date', '>', today());

        $bookings = $base()
            ->with(['user', 'room', 'assignedBy'])
            ->when($keyword !== '', function (Builder $query) use ($keyword) {
                $like = '%'.$keyword.'%';

                $query->where(fn (Builder $query) => $query->where('booking_code', 'like', $like)
                    ->orWhere('contact_name', 'like', $like)
                    ->orWhere('contact_phone', 'like', $like)
                    ->orWhereHas('user', fn ($user) => $user->where('full_name', 'like', $like)));
            })
            ->when($state === 'pending', fn (Builder $query) => $query->whereNull('assigned_at'))
            ->when($state === 'assigned', fn (Builder $query) => $query->whereNotNull('assigned_at'))
            ->orderByRaw('assigned_at is not null')
            ->orderBy('check_in_date')
            ->paginate(15)
            ->withQueryString();

        $pendingCount = $base()->whereNull('assigned_at')->count();

        $notFoundMessage = $bookings->isEmpty() && $keyword !== ''
            ? (preg_match('/^BK-/i', $keyword) ? 'Không tìm thấy đặt phòng có mã "'.$keyword.'". Đặt phòng không tồn tại.' : 'Không tìm thấy đặt phòng nào phù hợp.')
            : null;

        return view('host.room-assignments.index', compact('bookings', 'state', 'pendingCount', 'notFoundMessage'));
    }

    public function show(Booking $booking, RoomAssignmentService $assignments)
    {
        $booking->load(['user', 'room', 'roomType', 'assignedBy', 'roomAssignments' => fn ($query) => $query->with(['room', 'fromRoom', 'assignedBy'])]);

        $blockReason = $booking->assignmentBlockReason();
        $candidates = $blockReason ? collect() : $assignments->candidates($booking);
        $hasSuitable = $candidates->contains(fn (array $candidate) => $candidate['problem'] === null && ! $candidate['is_current']);

        return view('host.room-assignments.show', [
            'booking' => $booking,
            'blockReason' => $blockReason,
            'candidates' => $candidates,
            'hasSuitable' => $hasSuitable,
            'suggestion' => $blockReason || $hasSuitable ? null : $assignments->consolidationSuggestion($booking),
        ]);
    }

    public function store(Request $request, Booking $booking, RoomAssignmentService $assignments)
    {
        $validated = $request->validate([
            'room_id' => ['required', 'integer'],
            'note' => ['nullable', 'string', 'max:255'],
            'reason' => ['nullable', 'string', 'max:255'],
        ], [
            'room_id.required' => 'Vui lòng chọn phòng muốn phân bổ cho khách.',
            'room_id.integer' => 'Phòng được chọn không hợp lệ. Vui lòng chọn lại.',
            'note.max' => 'Ghi chú không được vượt quá 255 ký tự.',
            'reason.max' => 'Lý do xếp lại phòng không được vượt quá 255 ký tự.',
        ]);

        $fromRoom = $booking->assigned_at ? $booking->room : null;
        $reason = trim((string) ($validated['reason'] ?? '')) ?: null;

        if ($fromRoom && $fromRoom->id !== (int) $validated['room_id'] && ! $booking->assignmentBlockReason() && ! $reason) {
            return back()->withInput()->withErrors(['reason' => 'Đặt phòng '.$booking->booking_code.' đã được xếp phòng '.$fromRoom->room_code
                .'. Vui lòng nhập lý do xếp lại phòng.']);
        }

        try {
            $assignment = $assignments->assign($booking, (int) $validated['room_id'], Auth::user(), $validated['note'] ?? null, $reason);
        } catch (RoomAssignmentRejectedException $exception) {
            return back()->withInput()->withErrors(['room_id' => $exception->getMessage()]);
        } catch (\Throwable $exception) {
            Log::error('Phân phòng thất bại.', ['booking_id' => $booking->id, 'staff_id' => Auth::id(), 'exception' => $exception]);

            return back()->withInput()->withErrors(['room_id' => 'Phân phòng thất bại do lỗi hệ thống. Thông tin phân phòng chưa thay đổi, vui lòng thử lại.']);
        }

        $room = $assignment->room;
        $changed = $fromRoom && $fromRoom->id !== $room->id;

        $this->notifyGuest($booking->fresh(), $room, $changed);

        return redirect()->route('host.room-assignments.show', $booking)
            ->with('success', 'Đã phân phòng '.$room->room_code.' ('.$room->room_name.') cho đặt phòng '.$booking->booking_code
                .($changed ? ' (đổi từ phòng '.$fromRoom->room_code.')' : '').' lúc '.$assignment->assigned_at->format('H:i d/m/Y').'.');
    }

    public function consolidate(Request $request, Booking $booking, RoomAssignmentService $assignments)
    {
        $validated = $request->validate([
            'move_booking_id' => ['required', 'integer'],
            'from_room_id' => ['required', 'integer'],
            'to_room_id' => ['required', 'integer'],
        ]);

        try {
            ['moved' => $moved, 'assigned' => $assigned] = $assignments->applyConsolidation(
                $booking, (int) $validated['move_booking_id'], (int) $validated['from_room_id'], (int) $validated['to_room_id'], Auth::user());
        } catch (RoomAssignmentRejectedException $exception) {
            return back()->withErrors(['room_id' => $exception->getMessage()]);
        } catch (\Throwable $exception) {
            Log::error('Dồn phòng thất bại.', ['booking_id' => $booking->id, 'staff_id' => Auth::id(), 'exception' => $exception]);

            return back()->withErrors(['room_id' => 'Dồn phòng thất bại do lỗi hệ thống. Thông tin phân phòng chưa thay đổi, vui lòng thử lại.']);
        }

        $movedBooking = $moved->booking()->first();
        $this->notifyGuest($movedBooking, $moved->room, true);
        $this->notifyGuest($booking->fresh(), $assigned->room, false);

        return redirect()->route('host.room-assignments.show', $booking)
            ->with('success', 'Đã dồn phòng: chuyển đặt phòng '.$movedBooking->booking_code.' từ phòng '.$moved->fromRoom?->room_code
                .' sang '.$moved->room->room_code.', và xếp phòng '.$assigned->room->room_code.' cho đặt phòng '.$booking->booking_code.'.');
    }

    private function notifyGuest(Booking $booking, $room, bool $changed): void
    {
        if (! $booking->user_id) {
            return;
        }

        $message = 'Đặt phòng #'.$booking->booking_code.' của bạn '
            .($changed ? 'được chuyển sang phòng ' : 'đã được xếp phòng ')
            .$room->room_code.' ('.$room->room_name.', tầng '.$room->floor.'), cùng loại phòng bạn đã đặt.';

        notifyUser($booking->user_id, $changed ? 'Đặt phòng được đổi phòng' : 'Đặt phòng đã được xếp phòng', $message, 'info', [
            'booking_id' => $booking->id,
            'booking_code' => $booking->booking_code,
            'url' => route('guest.bookings.show', $booking),
        ]);
    }
}

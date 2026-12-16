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
    private const ASSIGNABLE = [BookingStatus::Pending->value, BookingStatus::AwaitingDeposit->value, BookingStatus::Confirmed->value];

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
        $booking->load(['user', 'room', 'assignedBy', 'roomAssignments' => fn ($query) => $query->with(['room', 'fromRoom', 'assignedBy'])]);

        $blockReason = $booking->assignmentBlockReason();
        $candidates = $blockReason ? collect() : $assignments->candidates($booking);

        return view('host.room-assignments.show', [
            'booking' => $booking,
            'blockReason' => $blockReason,
            'candidates' => $candidates,
            'hasSuitable' => $candidates->contains(fn (array $candidate) => $candidate['problem'] === null),
        ]);
    }

    public function store(Request $request, Booking $booking, RoomAssignmentService $assignments)
    {
        $validated = $request->validate([
            'room_id' => ['required', 'integer'],
            'note' => ['nullable', 'string', 'max:255'],
        ], [
            'room_id.required' => 'Vui lòng chọn phòng muốn phân bổ cho khách.',
            'room_id.integer' => 'Phòng được chọn không hợp lệ. Vui lòng chọn lại.',
            'note.max' => 'Ghi chú không được vượt quá 255 ký tự.',
        ]);

        $fromRoom = $booking->room;

        try {
            $assignment = $assignments->assign($booking, (int) $validated['room_id'], Auth::user(), $validated['note'] ?? null);
        } catch (RoomAssignmentRejectedException $exception) {
            return back()->withInput()->withErrors(['room_id' => $exception->getMessage()]);
        } catch (\Throwable $exception) {
            Log::error('Phân phòng thất bại.', ['booking_id' => $booking->id, 'staff_id' => Auth::id(), 'exception' => $exception]);

            return back()->withInput()->withErrors(['room_id' => 'Phân phòng thất bại do lỗi hệ thống. Thông tin phân phòng chưa thay đổi, vui lòng thử lại.']);
        }

        $room = $assignment->room;
        $changed = $fromRoom && $fromRoom->id !== $room->id;

        if ($changed) {
            notifyUser($booking->user, 'Đặt phòng được đổi phòng', 'Đặt phòng #'.$booking->booking_code.' của bạn được xếp vào phòng '
                .$room->room_name.' ('.$room->room_code.'), cùng loại phòng bạn đã đặt.', 'info', [
                    'booking_id' => $booking->id,
                    'booking_code' => $booking->booking_code,
                    'url' => route('guest.bookings.show', $booking),
                ]);
        }

        return redirect()->route('host.room-assignments.show', $booking)
            ->with('success', 'Đã phân phòng '.$room->room_code.' ('.$room->room_name.') cho đặt phòng '.$booking->booking_code
                .($changed ? ' (đổi từ phòng '.$fromRoom->room_code.')' : '').' lúc '.$assignment->assigned_at->format('H:i d/m/Y').'.');
    }
}

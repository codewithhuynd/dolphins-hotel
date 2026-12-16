<?php

namespace App\Http\Controllers\Host;

use App\Enums\BookingStatus;
use App\Exceptions\CheckInRejectedException;
use App\Http\Controllers\Controller;
use App\Http\Requests\CheckInRequest;
use App\Models\Booking;
use App\Services\CheckInService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

class CheckInController extends Controller
{
    public function index(Request $request)
    {
        $filters = $request->validate(['q' => ['nullable', 'string', 'max:100']]);
        $keyword = trim((string) ($filters['q'] ?? ''));

        if (preg_match('/^BK-[A-Z0-9]{4,}$/i', $keyword)) {
            if ($exact = Booking::where('booking_code', strtoupper($keyword))->first()) {
                return redirect()->route('host.check-in.show', $exact);
            }
        }

        $bookings = Booking::query()
            ->with(['user', 'room'])
            ->whereIn('status', [BookingStatus::AwaitingDeposit->value, BookingStatus::Confirmed->value])
            ->whereDate('check_in_date', '<=', today())
            ->whereDate('check_out_date', '>', today())
            ->when($keyword !== '', function (Builder $query) use ($keyword) {
                $like = '%'.$keyword.'%';

                $query->where(fn (Builder $query) => $query->where('booking_code', 'like', $like)
                    ->orWhere('contact_name', 'like', $like)
                    ->orWhere('contact_phone', 'like', $like)
                    ->orWhereHas('user', fn ($user) => $user->where('full_name', 'like', $like)));
            })
            ->orderBy('check_in_date')
            ->get();

        $notFoundMessage = $bookings->isEmpty() && $keyword !== ''
            ? (preg_match('/^BK-/i', $keyword) ? 'Không tìm thấy thông tin đặt phòng có mã "'.$keyword.'".' : 'Không tìm thấy đặt phòng nào phù hợp.')
            : null;

        return view('host.check-in.index', compact('bookings', 'notFoundMessage'));
    }

    public function show(Booking $booking)
    {
        $booking->load(['user', 'room', 'assignedBy', 'checkedInBy', 'stayGuests.recordedBy']);

        return view('host.check-in.show', [
            'booking' => $booking,
            'problems' => $booking->checkInProblems(),
        ]);
    }

    public function store(Request $request, Booking $booking, CheckInService $checkIns)
    {
        if ($problems = $booking->checkInProblems()) {
            return back()->withInput()->withErrors(['booking' => $problems[0][1]]);
        }

        $validated = app(CheckInRequest::class)->validated();

        try {
            $booking = $checkIns->checkIn($booking, $validated, Auth::user());
        } catch (CheckInRejectedException $exception) {
            return back()->withInput()->withErrors(['booking' => $exception->getMessage()]);
        } catch (\Throwable $exception) {
            Log::error('Check-in thất bại.', ['booking_id' => $booking->id, 'staff_id' => Auth::id(), 'exception' => $exception]);

            return back()->withInput()->withErrors(['booking' => 'Check-in thất bại do lỗi hệ thống. Trạng thái đặt phòng và phòng chưa thay đổi, vui lòng thử lại.']);
        }

        notifyUser($booking->user, 'Đã check-in thành công', 'Chào mừng bạn đến khách sạn! Bạn đã nhận phòng '
            .$booking->room->room_name.' cho booking #'.$booking->booking_code.'.', 'success', [
                'booking_id' => $booking->id,
                'booking_code' => $booking->booking_code,
                'url' => route('guest.bookings.show', ['booking' => $booking->id]),
            ]);

        return redirect()->route('host.bookings.show', $booking)
            ->with('success', 'Check-in thành công: khách '.$validated['full_name'].' đã nhận phòng '.$booking->room->room_code
                .' lúc '.$booking->checked_in_at->format('H:i d/m/Y').'.');
    }
}

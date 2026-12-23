<?php

namespace App\Http\Controllers\Host;

use App\Enums\BookingStatus;
use App\Enums\RoomStatus;
use App\Exceptions\CancellationRejectedException;
use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\RoomStatusLog;
use App\Services\BookingCancellationService;
use App\Services\BookingExpiryService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;

class BookingController extends Controller
{
    /** Ô "Việc cần làm" trên danh sách đặt phòng: mỗi mục là một bộ lọc bấm được. */
    private const TASKS = [
        'unassigned' => 'Đơn chưa xếp phòng',
        'arrivals' => 'Khách đến hôm nay',
        'departures' => 'Khách đi hôm nay',
        'overdue' => 'Khách ở quá hạn trả phòng',
    ];

    private function applyTask($query, string $task)
    {
        return match ($task) {
            'unassigned' => $query->where('status', BookingStatus::Confirmed->value)
                ->whereNull('assigned_at')
                ->whereDate('check_out_date', '>', today()),
            'arrivals' => $query->where('status', BookingStatus::Confirmed->value)->whereDate('check_in_date', today()),
            'departures' => $query->where('status', BookingStatus::CheckedIn->value)->whereDate('check_out_date', today()),
            'overdue' => $query->overdueStay(),
            default => $query,
        };
    }

    public function index(Request $request, BookingExpiryService $expiryService)
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(array_keys(BookingStatus::options()))],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'task' => ['nullable', Rule::in(array_keys(self::TASKS))],
        ], [
            'to.after_or_equal' => 'Ngày kết thúc phải bằng hoặc sau ngày bắt đầu.',
        ]);

        $keyword = trim((string) ($filters['q'] ?? ''));

        try {
            $expiryService->runThrottled();

            if ($this->looksLikeBookingCode($keyword)) {
                $exact = Booking::where('booking_code', strtoupper($keyword))->first();

                if ($exact) {
                    return redirect()->route('host.bookings.show', $exact);
                }
            }

            $bookings = Booking::with([
                'user',
                'room',
                'roomType',
                'cancellation',
                'depositPayment',
            ])
                ->when($keyword !== '', function ($query) use ($keyword) {
                    $like = '%'.$keyword.'%';

                    $query->where(function ($query) use ($like) {
                        $query->where('booking_code', 'like', $like)
                            ->orWhere('contact_name', 'like', $like)
                            ->orWhere('contact_phone', 'like', $like)
                            ->orWhere('contact_email', 'like', $like)
                            ->orWhereHas('user', fn ($user) => $user->where('full_name', 'like', $like)->orWhere('email', 'like', $like))
                            ->orWhereHas('room', fn ($room) => $room->where('room_code', 'like', $like))
                            ->orWhereHas('roomType', fn ($type) => $type->where('name', 'like', $like));
                    });
                })
                ->when($filters['status'] ?? null, fn ($query, string $status) => $query->where('status', $status))
                ->when($filters['from'] ?? null, fn ($query, string $from) => $query->whereDate('check_in_date', '>=', $from))
                ->when($filters['to'] ?? null, fn ($query, string $to) => $query->whereDate('check_in_date', '<=', $to))
                ->when($filters['task'] ?? null, fn ($query, string $task) => $this->applyTask($query, $task))
                ->when(in_array($filters['task'] ?? null, ['unassigned', 'arrivals'], true), fn ($query) => $query->orderBy('check_in_date'))
                ->when(in_array($filters['task'] ?? null, ['departures', 'overdue'], true), fn ($query) => $query->orderBy('check_out_date'))
                ->latest()
                ->paginate(15)
                ->withQueryString();

            $tasks = collect(self::TASKS)->map(fn (string $title, string $key) => [
                'key' => $key,
                'title' => $title,
                'count' => $this->applyTask(Booking::query(), $key)->count(),
            ])->values();

            $unassignedSoon = $this->applyTask(Booking::query(), 'unassigned')
                ->with('roomType')
                ->orderBy('check_in_date')
                ->limit(5)
                ->get();

            $overdueStays = Booking::overdueStay()->orderBy('check_out_date')->get(['id', 'booking_code', 'check_out_date']);
        } catch (\Throwable $exception) {
            return $this->loadFailed($request, $exception);
        }

        $notFoundMessage = null;

        if ($bookings->isEmpty()) {
            $notFoundMessage = match (true) {
                $this->looksLikeBookingCode($keyword) => 'Không tìm thấy phiếu đặt phòng có mã "'.$keyword.'". Vui lòng kiểm tra lại mã.',
                collect($filters)->filter(fn ($value) => filled($value))->isNotEmpty() => 'Không tìm thấy phiếu đặt phòng nào khớp với tiêu chí tìm kiếm.',
                default => 'Chưa có phiếu đặt phòng nào trên hệ thống.',
            };
        }

        return view('host.bookings.index', [
            'bookings' => $bookings,
            'statusOptions' => BookingStatus::options(),
            'notFoundMessage' => $notFoundMessage,
            'tasks' => $tasks,
            'activeTask' => $filters['task'] ?? null,
            'unassignedSoon' => $unassignedSoon,
            'overdueStays' => $overdueStays,
        ]);
    }

    public function show(Request $request, Booking $booking)
    {
        try {
            $booking->load([
                'user',
                'createdBy',
                'confirmedBy',
                'room',
                'roomType',
                'depositPayment',
                'transactions.recordedBy',
                'cancellation.cancelledBy',
                'charges.createdBy',
                'roomAssignments' => fn ($query) => $query->with(['room', 'fromRoom', 'assignedBy']),
            ]);

            $liveVersion = $booking->liveVersion();
        } catch (\Throwable $exception) {
            return $this->loadFailed($request, $exception);
        }

        return view('host.bookings.show', compact('booking', 'liveVersion'));
    }

    public function status(Booking $booking)
    {
        return response()->json([
            'version' => $booking->liveVersion(),
            'status' => $booking->status,
            'status_label' => $booking->displayStatusLabel(),
        ]);
    }

    private function looksLikeBookingCode(string $keyword): bool
    {
        return (bool) preg_match('/^BK-[A-Z0-9]{4,}$/i', $keyword);
    }

    private function loadFailed(Request $request, \Throwable $exception)
    {
        Log::error('Không tải được thông tin đặt phòng (quản trị).', ['user_id' => Auth::id(), 'url' => $request->fullUrl(), 'exception' => $exception]);

        return response()->view('errors.booking-load-failed', [
            'retryUrl' => $request->fullUrl(),
            'backUrl' => route('host.bookings.index'),
        ], 503);
    }

    public function checkOut(Booking $booking)
    {
        $result = DB::transaction(function () use ($booking) {
            $booking = Booking::query()->whereKey($booking->id)->lockForUpdate()->firstOrFail();

            if (! $booking->hasStatus(BookingStatus::CheckedIn)) {
                return ['error' => 'Booking chưa check-in hoặc đã trả phòng.'];
            }

            $remaining = $booking->remainingToPay();

            if ($remaining > 0) {
                return ['error' => 'Khách còn phải trả '.number_format($remaining, 0, ',', '.').' VND. Vui lòng thu tiền trước khi trả phòng.'];
            }

            $newCheckOut = today()->max($booking->check_in_date->copy()->addDay());
            $leavingEarly = $booking->check_out_date->gt($newCheckOut);

            $booking->update(array_merge([
                'status' => BookingStatus::Completed->value,
                'checked_out_at' => now(),
                'checked_out_by_user_id' => Auth::id(),
            ], $leavingEarly ? [
                'original_check_out_date' => $booking->check_out_date->toDateString(),
                'check_out_date' => $newCheckOut->toDateString(),
            ] : []));

            $booking->room?->changeStatus(RoomStatus::Cleaning, [
                'source' => RoomStatusLog::SOURCE_CHECK_OUT,
                'booking_id' => $booking->id,
                'note' => $leavingEarly ? 'Khách trả phòng sớm.' : null,
            ]);

            return ['booking' => $booking, 'early' => $leavingEarly];
        });

        if (isset($result['error'])) {
            return back()->with('error', $result['error']);
        }

        $booking = $result['booking'];

        notifyUser($booking->user, 'Đã checkout thành công', 'Khách sạn đã xác nhận bạn đã trả phòng cho booking #'.$booking->booking_code.'. Cảm ơn bạn đã lưu trú!', 'info', [
            'booking_id' => $booking->id,
            'booking_code' => $booking->booking_code,
            'url' => route('guest.bookings.show', ['booking' => $booking->id]),
        ]);

        return back()->with('success', 'Check-out thành công. Đặt phòng đã hoàn tất, phòng chuyển sang trạng thái dọn phòng.'
            .($result['early'] ? ' Khách trả phòng sớm: các đêm còn lại đã được mở cho khách khác đặt.' : ''))
            ->with('invoice_url', route('host.bookings.invoice', $booking));
    }

    public function cancel(Request $request, Booking $booking, BookingCancellationService $cancellations)
    {
        if ($blockReason = $booking->cancellationBlockReason()) {
            return back()->with('error', $blockReason);
        }

        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:1000'],
        ], [
            'reason.required' => 'Vui lòng nhập lý do.',
            'reason.max' => 'Lý do không được vượt quá 1000 ký tự.',
        ]);

        try {
            $cancellation = $cancellations->cancel($booking, byHotel: true, userId: Auth::id(), reason: $validated['reason']);
        } catch (CancellationRejectedException $exception) {
            return back()->with('error', $exception->getMessage());
        } catch (\Throwable $exception) {
            Log::error('Nhân viên huỷ đặt phòng thất bại.', ['booking_id' => $booking->id, 'staff_id' => Auth::id(), 'exception' => $exception]);

            return back()->withInput()->with('error', 'Hủy đặt phòng thất bại do lỗi hệ thống. Đặt phòng vẫn giữ nguyên trạng thái, vui lòng thử lại.');
        }

        $refund = (float) $cancellation->refund_amount;
        $refundText = number_format($refund, 0, ',', '.').' VND';

        notifyUser($booking->user, 'Booking đã bị hủy', 'Khách sạn đã hủy booking #'.$booking->booking_code.'. Lý do: '.$validated['reason']
            .($refund > 0 ? '. Bạn sẽ được hoàn '.$refundText.', vui lòng cung cấp tài khoản nhận tiền.' : ''), 'warning', [
                'booking_id' => $booking->id,
                'booking_code' => $booking->booking_code,
                'url' => route('guest.bookings.index'),
            ]);

        return back()->with('success', 'Đã hủy đặt phòng '.$booking->booking_code.'.'
            .($refund > 0 ? ' Khách đã thanh toán '.$refundText.', cần hoàn lại toàn bộ (xử lý tại mục Hoàn tiền).' : ''));
    }
}

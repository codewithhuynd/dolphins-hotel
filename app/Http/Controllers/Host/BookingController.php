<?php

namespace App\Http\Controllers\Host;

use App\Enums\BookingStatus;
use App\Enums\PaymentStatus;
use App\Enums\PaymentType;
use App\Enums\RoomStatus;
use App\Exceptions\CancellationRejectedException;
use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Payment;
use App\Models\Room;
use App\Models\RoomStatusLog;
use App\Services\BookingCancellationService;
use App\Services\BookingConfirmationMailer;
use App\Services\BookingExpiryService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class BookingController extends Controller
{
    public function index(Request $request, BookingExpiryService $expiryService)
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(array_keys(BookingStatus::options()))],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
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
                'cancellation',
                'depositPayment',
                'finalPayment',
            ])
                ->when($keyword !== '', function ($query) use ($keyword) {
                    $like = '%'.$keyword.'%';

                    $query->where(function ($query) use ($like) {
                        $query->where('booking_code', 'like', $like)
                            ->orWhere('contact_name', 'like', $like)
                            ->orWhere('contact_phone', 'like', $like)
                            ->orWhere('contact_email', 'like', $like)
                            ->orWhereHas('user', fn ($user) => $user->where('full_name', 'like', $like)->orWhere('email', 'like', $like))
                            ->orWhereHas('room', fn ($room) => $room->where('room_name', 'like', $like)->orWhere('room_code', 'like', $like));
                    });
                })
                ->when($filters['status'] ?? null, fn ($query, string $status) => $query->where('status', $status))
                ->when($filters['from'] ?? null, fn ($query, string $from) => $query->whereDate('check_in_date', '>=', $from))
                ->when($filters['to'] ?? null, fn ($query, string $to) => $query->whereDate('check_in_date', '<=', $to))
                ->latest()
                ->paginate(15)
                ->withQueryString();

            $pendingCount = Booking::where('status', BookingStatus::Pending->value)->count();

            $attention = array_values(array_filter([
                [
                    'title' => 'Khách ở quá hạn trả phòng',
                    'hint' => 'Làm thủ tục check-out (thu thêm phụ thu nếu có) để phòng được dọn cho khách kế tiếp.',
                    'route' => 'host.bookings.show',
                    'bookings' => Booking::overdueStay()->orderBy('check_out_date')->get(['id', 'booking_code']),
                ],
                [
                    'title' => 'Minh chứng cọc chưa được duyệt dù đã tới ngày nhận phòng',
                    'hint' => 'Kiểm tra tài khoản ngân hàng rồi duyệt hoặc hủy phiếu.',
                    'route' => 'host.bookings.show',
                    'bookings' => Booking::unreviewedDepositProof()->orderBy('check_in_date')->get(['id', 'booking_code']),
                ],
            ], fn (array $item) => $item['bookings']->isNotEmpty()));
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
            'pendingCount' => $pendingCount,
            'attention' => $attention,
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
                'depositPayment',
                'finalPayment',
                'payments',
                'cancellation.cancelledBy',
                'charges.createdBy',
            ]);

            $liveVersion = $booking->liveVersion();

            $confirmationProblems = $booking->hasStatus(BookingStatus::Pending) ? $booking->confirmationProblems() : [];
        } catch (\Throwable $exception) {
            return $this->loadFailed($request, $exception);
        }

        return view('host.bookings.show', compact('booking', 'liveVersion', 'confirmationProblems'));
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

    public function confirm(Booking $booking)
    {
        if (! $booking->hasStatus(BookingStatus::Pending)) {
            return back()->with('error', $this->alreadyHandledMessage($booking));
        }

        try {
            $result = DB::transaction(function () use ($booking) {
                $locked = Booking::query()->whereKey($booking->id)->lockForUpdate()->firstOrFail();

                if (! $locked->hasStatus(BookingStatus::Pending)) {
                    return ['error' => $this->alreadyHandledMessage($locked)];
                }

                Room::query()->whereKey($locked->room_id)->lockForUpdate()->first();

                if ($problems = $locked->confirmationProblems()) {
                    return ['problems' => $problems];
                }

                $locked->update([
                    'status' => BookingStatus::AwaitingDeposit->value,
                    'confirmed_at' => now(),
                    'confirmed_by_user_id' => Auth::id(),
                ]);

                if (! $locked->assigned_at) {
                    $locked->update(['assigned_at' => now(), 'assigned_by_user_id' => Auth::id()]);

                    $locked->roomAssignments()->create([
                        'room_id' => $locked->room_id,
                        'note' => 'Tự phân phòng khách đã chọn khi xác nhận đặt phòng.',
                        'assigned_by_user_id' => Auth::id(),
                        'assigned_at' => $locked->assigned_at,
                    ]);
                }

                $deposit = Payment::firstOrCreate(
                    [
                        'booking_id' => $locked->id,
                        'type' => PaymentType::Deposit->value,
                    ],
                    [
                        'transaction_code' => 'DEP-'.strtoupper(Str::random(10)),
                        'deposit_amount' => $locked->deposit_amount,
                        'payment_method' => 'banking',
                        'status' => PaymentStatus::Unpaid->value,
                        'deposit_deadline' => now()->addHours(config('hotel.deposit_deadline_hours', 24)),
                    ]
                );

                return ['booking' => $locked, 'deposit' => $deposit];
            });
        } catch (\Throwable $exception) {
            Log::error('Xác nhận đặt phòng thất bại.', ['booking_id' => $booking->id, 'staff_id' => Auth::id(), 'exception' => $exception]);

            return back()->with('error', 'Xác nhận đặt phòng thất bại do lỗi hệ thống. Phiếu vẫn giữ trạng thái "Chờ xác nhận", vui lòng thử lại.');
        }

        if (isset($result['error'])) {
            return back()->with('error', $result['error']);
        }

        if (isset($result['problems'])) {
            return back()->withErrors(['confirm' => $result['problems']])
                ->with('error', 'Không thể xác nhận phiếu '.$booking->booking_code.'. Vui lòng kiểm tra:');
        }

        $confirmed = $result['booking'];
        $deposit = $result['deposit'];
        $deadline = $deposit->deposit_deadline?->format('H:i d/m/Y');

        notifyUser($confirmed->user, 'Đặt phòng đã được xác nhận', 'Khách sạn đã xác nhận booking #'.$confirmed->booking_code.'. Vui lòng đặt cọc '
            .number_format((float) $deposit->deposit_amount, 0, ',', '.').' VND trước '.$deadline.'.', 'success', [
                'booking_id' => $confirmed->id,
                'booking_code' => $confirmed->booking_code,
                'url' => route('guest.bookings.show', ['booking' => $confirmed->id]),
            ]);

        $mailSent = app(BookingConfirmationMailer::class)->send($confirmed, $deposit);

        return back()->with('success', 'Đã xác nhận phiếu '.$confirmed->booking_code.'. Trạng thái: Chờ đặt cọc. '
            .'Tiền cọc '.number_format((float) $deposit->deposit_amount, 0, ',', '.').' VND, hạn chót '.$deadline.'.'
            .($mailSent ? ' Đã gửi email thông báo cho khách.' : ' Lưu ý: chưa gửi được email cho khách, hãy liên hệ khách qua số '.$confirmed->contact_phone.'.'));
    }

    private function alreadyHandledMessage(Booking $booking): string
    {
        return 'Phiếu '.$booking->booking_code.' đã được xử lý trước đó (trạng thái hiện tại: '
            .$booking->displayStatusLabel().'), không thể xác nhận.';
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

        $wasPending = $booking->hasStatus(BookingStatus::Pending);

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

        if ($wasPending) {
            notifyUser($booking->user, 'Yêu cầu đặt phòng bị từ chối', 'Khách sạn đã từ chối yêu cầu đặt phòng #'.$booking->booking_code.'. Lý do: '.$validated['reason'], 'warning', [
                'booking_id' => $booking->id,
                'booking_code' => $booking->booking_code,
                'url' => route('guest.bookings.show', ['booking' => $booking->id]),
            ]);

            return back()->with('success', 'Đã từ chối yêu cầu đặt phòng '.$booking->booking_code.' và lưu lý do.');
        }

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

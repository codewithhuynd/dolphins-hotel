<?php

namespace App\Http\Controllers\Host;

use App\Enums\BookingStatus;
use App\Enums\UserRole;
use App\Exceptions\RefundRejectedException;
use App\Http\Controllers\Controller;
use App\Http\Requests\RecordRefundRequest;
use App\Mail\RefundCompletedMail;
use App\Models\Booking;
use App\Models\RefundTransaction;
use App\Services\RefundService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

class RefundController extends Controller
{
    public function index(Request $request)
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'state' => ['nullable', 'in:pending,done,none,all'],
        ]);

        $keyword = trim((string) ($filters['q'] ?? ''));
        $state = $filters['state'] ?? 'pending';

        if (preg_match('/^BK-[A-Z0-9]{4,}$/i', $keyword)) {
            if ($exact = Booking::where('booking_code', strtoupper($keyword))->first()) {
                return redirect()->route('host.refunds.show', $exact);
            }
        }

        $base = fn () => Booking::query()
            ->where('status', BookingStatus::Cancelled->value)
            ->whereHas('cancellation', fn (Builder $query) => $query->where(fn (Builder $query) => $query
                ->where('refund_amount', '>', 0)
                ->orWhere('forfeited_amount', '>', 0)));

        $bookings = $base()
            ->with(['user', 'room', 'cancellation' => fn ($query) => $query->withSum('refunds', 'amount')])
            ->when($keyword !== '', function (Builder $query) use ($keyword) {
                $like = '%'.$keyword.'%';

                $query->where(fn (Builder $query) => $query->where('booking_code', 'like', $like)
                    ->orWhere('contact_name', 'like', $like)
                    ->orWhere('contact_phone', 'like', $like)
                    ->orWhereHas('user', fn ($user) => $user->where('full_name', 'like', $like)->orWhere('email', 'like', $like)));
            })
            ->when($state === 'pending', fn (Builder $query) => $query->whereHas('cancellation', fn ($c) => $c
                ->where('refund_amount', '>', 0)->where('refund_completed', false)))
            ->when($state === 'done', fn (Builder $query) => $query->whereHas('cancellation', fn ($c) => $c
                ->where('refund_amount', '>', 0)->where('refund_completed', true)))
            ->when($state === 'none', fn (Builder $query) => $query->whereHas('cancellation', fn ($c) => $c
                ->where('refund_amount', '<=', 0)))
            ->latest('updated_at')
            ->paginate(15)
            ->withQueryString();

        $pendingCount = $base()->whereHas('cancellation', fn ($c) => $c->where('refund_amount', '>', 0)->where('refund_completed', false))->count();

        $notFoundMessage = null;

        if ($bookings->isEmpty() && $keyword !== '') {
            $notFoundMessage = preg_match('/^BK-/i', $keyword)
                ? 'Không tìm thấy thông tin đặt phòng có mã "'.$keyword.'".'
                : 'Không tìm thấy đặt phòng đã hủy nào phù hợp.';
        }

        return view('host.refunds.index', compact('bookings', 'state', 'pendingCount', 'notFoundMessage'));
    }

    public function show(Booking $booking, RefundService $refunds)
    {
        if (! $booking->hasStatus(BookingStatus::Cancelled)) {
            return redirect()->route('host.refunds.index', ['state' => 'all'])
                ->with('error', $refunds->blockReason($booking));
        }

        $booking->load([
            'user', 'room',
            'cancellation.cancelledBy', 'cancellation.approvedBy', 'cancellation.approvalRequestedBy',
            'cancellation.refunds.refundedBy', 'cancellation.refunds.paymentTransaction',
            'transactions' => fn ($query) => $query->with('recordedBy')->oldest('recorded_at'),
        ]);

        $cancellation = $booking->cancellation;

        if (! $cancellation || ((float) $cancellation->refund_amount <= 0 && (float) $cancellation->forfeited_amount <= 0)) {
            return redirect()->route('host.refunds.index', ['state' => 'all'])
                ->with('error', $refunds->blockReason($booking));
        }

        $user = Auth::user();

        return view('host.refunds.show', [
            'booking' => $booking,
            'cancellation' => $cancellation,
            'blockReason' => $refunds->blockReason($booking),
            'sources' => $refunds->sources($booking),
            'refunded' => $cancellation->refundedAmount(),
            'remaining' => $cancellation->remainingRefund(),
            'needsApproval' => ! $user->isHost() && $cancellation->needsOwnerApproval(),
            'canApprove' => $user->isHost() && $cancellation->needsOwnerApproval(),
            'idempotencyKey' => old('idempotency_key', (string) Str::uuid()),
        ]);
    }

    public function store(Request $request, Booking $booking, RefundService $refunds)
    {
        $backToForm = redirect()->route('host.refunds.show', $booking);

        $alreadyRecorded = RefundTransaction::where('idempotency_key', (string) $request->input('idempotency_key'))
            ->where('booking_id', $booking->id)
            ->first();

        if ($alreadyRecorded) {
            return $backToForm->with('success', 'Giao dịch hoàn tiền '.$alreadyRecorded->refund_code.' đã được ghi nhận trước đó, hệ thống không ghi trùng.')
                ->with('highlight', $alreadyRecorded->id);
        }

        $validated = app(RecordRefundRequest::class)->validated();

        try {
            $refund = $refunds->record($booking, $validated, Auth::user());
        } catch (RefundRejectedException $exception) {
            return $backToForm->withInput()->withErrors([$exception->field => $exception->getMessage()]);
        } catch (\Throwable $exception) {
            Log::error('Ghi nhận hoàn tiền thất bại.', ['booking_id' => $booking->id, 'staff_id' => Auth::id(), 'exception' => $exception]);

            return $backToForm->withInput()
                ->withErrors(['refund' => 'Lưu giao dịch hoàn tiền thất bại do lỗi hệ thống. Trạng thái hoàn tiền chưa thay đổi, vui lòng thử lại.']);
        }

        $cancellation = $booking->cancellation()->first();
        $remaining = $cancellation->remainingRefund();
        $amountText = number_format((float) $refund->amount, 0, ',', '.').' VND';

        notifyUser($booking->user, 'Khách sạn đã hoàn tiền', 'Đã hoàn '.$amountText.' ('.mb_strtolower($refund->methodLabel()).') cho booking #'
            .$booking->booking_code.'.', 'success', [
                'booking_id' => $booking->id,
                'booking_code' => $booking->booking_code,
                'url' => route('guest.bookings.show', $booking),
            ]);

        $this->sendMail($booking, $cancellation, $refund);

        return $backToForm
            ->with('success', 'Đã ghi nhận giao dịch hoàn tiền '.$refund->refund_code.': '.$amountText.' ('.$refund->methodLabel().'). '
                .($remaining > 0
                    ? 'Khách còn được hoàn '.number_format($remaining, 0, ',', '.').' VND.'
                    : 'Đã hoàn tiền đầy đủ cho đặt phòng '.$booking->booking_code.'.'))
            ->with('highlight', $refund->id);
    }

    public function requestApproval(Booking $booking)
    {
        $cancellation = $booking->cancellation;

        if (! $cancellation || ! $cancellation->needsOwnerApproval() || $cancellation->refund_completed) {
            return back()->with('error', 'Khoản hoàn tiền này không cần chủ khách sạn xác nhận.');
        }

        $cancellation->update([
            'refund_approval_requested_at' => now(),
            'refund_approval_requested_by' => Auth::id(),
        ]);

        notifyRole([UserRole::Host->value], 'Cần duyệt hoàn tiền', Auth::user()->full_name.' đề nghị duyệt hoàn '
            .number_format((float) $cancellation->refund_amount, 0, ',', '.').' VND cho booking #'.$booking->booking_code.'.', 'warning', [
                'booking_id' => $booking->id,
                'booking_code' => $booking->booking_code,
                'url' => route('host.refunds.show', $booking),
            ]);

        return back()->with('success', 'Đã chuyển chủ khách sạn xác nhận khoản hoàn tiền. Bạn sẽ nhận được thông báo khi được duyệt.');
    }

    public function approve(Booking $booking)
    {
        $cancellation = $booking->cancellation;

        if (! $cancellation || ! $cancellation->needsOwnerApproval() || $cancellation->refund_completed) {
            return back()->with('error', 'Khoản hoàn tiền này không cần (hoặc đã được) duyệt.');
        }

        $cancellation->update([
            'refund_approved_at' => now(),
            'refund_approved_by' => Auth::id(),
        ]);

        if ($cancellation->refund_approval_requested_by) {
            notifyUser($cancellation->refund_approval_requested_by, 'Đã duyệt hoàn tiền', 'Chủ khách sạn đã duyệt hoàn tiền cho booking #'
                .$booking->booking_code.'. Bạn có thể thực hiện hoàn tiền.', 'success', [
                    'booking_id' => $booking->id,
                    'booking_code' => $booking->booking_code,
                    'url' => route('host.refunds.show', $booking),
                ]);
        }

        return back()->with('success', 'Đã duyệt hoàn tiền cho đặt phòng '.$booking->booking_code.'.');
    }

    private function sendMail(Booking $booking, $cancellation, RefundTransaction $refund): void
    {
        $email = $booking->user?->email ?: $booking->contact_email;

        if (blank($email)) {
            return;
        }

        try {
            Mail::to($email)->send(new RefundCompletedMail($cancellation, $refund));
        } catch (\Throwable $exception) {
            report($exception);
        }
    }
}

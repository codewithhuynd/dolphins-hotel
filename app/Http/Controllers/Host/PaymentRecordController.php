<?php

namespace App\Http\Controllers\Host;

use App\Enums\BookingStatus;
use App\Exceptions\PaymentRejectedException;
use App\Http\Controllers\Controller;
use App\Http\Requests\RecordPaymentRequest;
use App\Models\Booking;
use App\Models\PaymentTransaction;
use App\Services\PaymentRecordingService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class PaymentRecordController extends Controller
{
    private const PAID_SUM_SQL = "(select coalesce(sum(amount), 0) from payment_transactions where payment_transactions.booking_id = bookings.id and payment_transactions.status = 'success')";

    public function index(Request $request)
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'state' => ['nullable', 'in:owing,paid'],
        ]);

        $keyword = trim((string) ($filters['q'] ?? ''));

        if (preg_match('/^BK-[A-Z0-9]{4,}$/i', $keyword)) {
            if ($exact = Booking::where('booking_code', strtoupper($keyword))->first()) {
                return redirect()->route('host.payments.record', $exact);
            }
        }

        $bookings = Booking::query()
            ->with(['user', 'room'])
            ->select('bookings.*')
            ->selectRaw(self::PAID_SUM_SQL.' as paid_sum')
            ->where('status', '!=', BookingStatus::Pending->value)
            ->when($keyword !== '', function (Builder $query) use ($keyword) {
                $like = '%'.$keyword.'%';

                $query->where(fn (Builder $query) => $query->where('booking_code', 'like', $like)
                    ->orWhere('contact_name', 'like', $like)
                    ->orWhere('contact_phone', 'like', $like)
                    ->orWhere('contact_email', 'like', $like)
                    ->orWhereHas('user', fn ($user) => $user->where('full_name', 'like', $like)->orWhere('email', 'like', $like)));
            })
            ->when(($filters['state'] ?? null) === 'owing', fn (Builder $query) => $query
                ->where('status', '!=', BookingStatus::Cancelled->value)
                ->whereRaw('(bookings.total_price + bookings.extra_charges_total) > '.self::PAID_SUM_SQL))
            ->when(($filters['state'] ?? null) === 'paid', fn (Builder $query) => $query
                ->whereRaw('(bookings.total_price + bookings.extra_charges_total) <= '.self::PAID_SUM_SQL))
            ->latest()
            ->paginate(15)
            ->withQueryString();

        $notFoundMessage = null;

        if ($bookings->isEmpty()) {
            $notFoundMessage = preg_match('/^BK-/i', $keyword)
                ? 'Không tìm thấy thông tin đặt phòng có mã "'.$keyword.'".'
                : 'Không tìm thấy đặt phòng nào phù hợp.';
        }

        return view('host.payments.bookings', compact('bookings', 'notFoundMessage'));
    }

    public function show(Booking $booking)
    {
        $booking->load(['user', 'room', 'transactions' => fn ($query) => $query->with('recordedBy')->latest('recorded_at')->latest('id')]);

        return view('host.payments.record', [
            'booking' => $booking,
            'paid' => $booking->paidAmount(),
            'remaining' => $booking->remainingToPay(),
            'blockReason' => $booking->paymentBlockReason(),
            'idempotencyKey' => old('idempotency_key', (string) Str::uuid()),
        ]);
    }

    public function store(Request $request, Booking $booking, PaymentRecordingService $recorder)
    {
        $backToForm = redirect()->route('host.payments.record', $booking);

        if ($request->input('action') === 'edit') {
            return $backToForm->withInput();
        }

        $alreadyRecorded = PaymentTransaction::where('idempotency_key', (string) $request->input('idempotency_key'))
            ->where('booking_id', $booking->id)
            ->first();

        if ($alreadyRecorded) {
            return $backToForm->with('success', 'Giao dịch '.$alreadyRecorded->transaction_code.' đã được ghi nhận trước đó, hệ thống không ghi trùng.')
                ->with('highlight', $alreadyRecorded->id);
        }

        $validated = app(RecordPaymentRequest::class)->validated();

        if ($request->input('action') !== 'confirm') {
            return view('host.payments.record-review', [
                'booking' => $booking->load(['user', 'room']),
                'data' => $validated,
                'paid' => $booking->paidAmount(),
                'remaining' => $booking->remainingToPay(),
            ]);
        }

        try {
            $transaction = $recorder->record($booking, $validated, Auth::id());
        } catch (PaymentRejectedException $exception) {
            return $backToForm->withInput()->withErrors(['booking' => $exception->getMessage()]);
        } catch (\Throwable $exception) {
            Log::error('Ghi nhận thanh toán thất bại.', ['booking_id' => $booking->id, 'staff_id' => Auth::id(), 'exception' => $exception]);

            return $backToForm->withInput()
                ->withErrors(['booking' => 'Không thể ghi nhận thanh toán do lỗi hệ thống. Dữ liệu chưa thay đổi, vui lòng thử lại.']);
        }

        $booking->refresh();
        $remaining = $booking->remainingToPay();

        notifyUser($booking->user, 'Khách sạn đã ghi nhận thanh toán', 'Đã ghi nhận '.number_format((float) $transaction->amount, 0, ',', '.')
            .' VND cho booking #'.$booking->booking_code.'. Còn lại: '.number_format($remaining, 0, ',', '.').' VND.', 'success', [
                'booking_id' => $booking->id,
                'booking_code' => $booking->booking_code,
                'url' => route('guest.bookings.show', $booking),
            ]);

        return $backToForm
            ->with('success', 'Đã ghi nhận giao dịch '.$transaction->transaction_code.': '
                .number_format((float) $transaction->amount, 0, ',', '.').' VND ('.$transaction->methodLabel().'). '
                .($remaining > 0
                    ? 'Khách còn phải trả '.number_format($remaining, 0, ',', '.').' VND.'
                    : 'Khách đã thanh toán đủ.'))
            ->with('highlight', $transaction->id);
    }
}

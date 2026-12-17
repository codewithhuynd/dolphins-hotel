<?php

namespace App\Http\Controllers\Host;

use App\Enums\BookingStatus;
use App\Enums\PaymentStatus;
use App\Enums\PaymentType;
use App\Exceptions\PaymentRejectedException;
use App\Http\Controllers\Controller;
use App\Mail\PaymentConfirmedMail;
use App\Models\Payment;
use App\Models\PaymentTransaction;
use App\Services\DepositPaymentService;
use App\Services\PaymentRecordingService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;

class PaymentController extends Controller
{
    public function __construct(
        protected DepositPaymentService $depositPaymentService
    ) {}

    public function index(Request $request)
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(array_keys(PaymentStatus::options()))],
            'type' => ['nullable', Rule::in(array_keys(PaymentType::options()))],
        ]);

        $expiredCount = Cache::add('payments:expiry-ran', true, now()->addMinutes(5))
            ? $this->depositPaymentService->expireOverduePayments()
            : 0;

        $payments = Payment::with([
            'booking.user',
            'booking.room',
        ])
            ->when($filters['q'] ?? null, function ($query, string $keyword) {
                $like = '%'.$keyword.'%';

                $query->where(function ($query) use ($like) {
                    $query->where('transaction_code', 'like', $like)
                        ->orWhereHas('booking', function ($booking) use ($like) {
                            $booking->where('booking_code', 'like', $like)
                                ->orWhere('contact_name', 'like', $like)
                                ->orWhereHas('user', fn ($user) => $user->where('full_name', 'like', $like)->orWhere('email', 'like', $like));
                        });
                });
            })
            ->when($filters['status'] ?? null, fn ($query, string $status) => $query->where('status', $status))
            ->when($filters['type'] ?? null, fn ($query, string $type) => $query->where('type', $type))
            ->latest()
            ->paginate(15)
            ->withQueryString();

        return view('host.payments.index', [
            'payments' => $payments,
            'expiredCount' => $expiredCount,
            'statusOptions' => PaymentStatus::options(),
            'typeOptions' => PaymentType::options(),
        ]);
    }

    public function show(Payment $payment)
    {
        $payment->load([
            'booking.user',
            'booking.room',
            'booking.payments',
        ]);

        return view(
            'host.payments.show',
            compact('payment')
        );
    }

    public function confirm(Request $request, Payment $payment, PaymentRecordingService $recorder)
    {
        $booking = $payment->booking;

        if ($payment->isPaid()) {
            return back()->with('error', 'Khoản thanh toán này đã được xác nhận trước đó.');
        }

        if ($payment->isFinal()) {
            return back()->with('error', 'Khoản thanh toán cuối không còn dùng. Vui lòng ghi nhận tiền tại trang "Thu tiền theo đặt phòng".');
        }

        if (! $booking?->hasStatus(BookingStatus::AwaitingDeposit)) {
            return back()->with('error', 'Booking chưa ở bước chờ đặt cọc.');
        }

        $method = $payment->payment_method === 'cash' ? PaymentTransaction::METHOD_CASH : PaymentTransaction::METHOD_BANKING;
        $remaining = $booking->remainingToPay();

        $request->merge([
            'amount' => preg_replace('/[\s.,]/', '', (string) $request->input('amount')),
            'transaction_code' => strtoupper(preg_replace('/\s+/', '', (string) $request->input('transaction_code'))) ?: null,
        ]);

        $validated = $request->validate([
            'amount' => ['required', 'integer', 'min:1', 'max:'.max((int) floor($remaining), 0)],
            'transaction_code' => [
                Rule::requiredIf($method === PaymentTransaction::METHOD_BANKING), 'nullable', 'string', 'max:100',
                Rule::unique('payment_transactions', 'reference_code')->where('method', PaymentTransaction::METHOD_BANKING),
            ],
            'received_confirmed' => ['accepted'],
            'idempotency_key' => ['required', 'string', 'max:64'],
        ], [
            'amount.required' => 'Vui lòng nhập số tiền thực nhận.',
            'amount.integer' => 'Số tiền không hợp lệ (chỉ gồm chữ số).',
            'amount.min' => 'Số tiền phải lớn hơn 0.',
            'amount.max' => 'Số tiền không được vượt quá số khách còn phải trả ('.number_format($remaining, 0, ',', '.').' VND).',
            'transaction_code.required' => 'Vui lòng nhập mã giao dịch ngân hàng để đối soát.',
            'transaction_code.unique' => 'Mã giao dịch ngân hàng này đã được ghi nhận trước đó, không thể ghi trùng.',
            'received_confirmed.accepted' => $method === PaymentTransaction::METHOD_CASH
                ? 'Bạn cần xác nhận đã nhận đủ tiền mặt từ khách.'
                : 'Bạn cần xác nhận đã kiểm tra tiền đã vào tài khoản.',
        ]);

        try {
            $transaction = $recorder->record($booking, [
                'amount' => $validated['amount'],
                'method' => $method,
                'reference_code' => $method === PaymentTransaction::METHOD_BANKING ? $validated['transaction_code'] : null,
                'note' => 'Duyệt '.mb_strtolower($payment->displayTypeLabel()).' '.$payment->transaction_code.'.',
                'idempotency_key' => $validated['idempotency_key'],
            ], Auth::id());
        } catch (PaymentRejectedException $exception) {
            return back()->withInput()->with('error', $exception->getMessage());
        }

        $payment->refresh();
        $booking->refresh();

        if (! $payment->isPaid()) {
            $payment->update(['status' => PaymentStatus::Unpaid->value]);
            $shortfall = number_format($booking->depositShortfall(), 0, ',', '.');

            notifyUser($booking->user, 'Khách sạn đã nhận một phần tiền cọc', 'Đã ghi nhận '.number_format((float) $transaction->amount, 0, ',', '.')
                .' VND cho booking #'.$booking->booking_code.'. Còn thiếu '.$shortfall.' VND tiền cọc, vui lòng thanh toán trước hạn.', 'warning', [
                    'payment_id' => $payment->id,
                    'booking_id' => $booking->id,
                    'url' => route('guest.payments.show', ['payment' => $payment->id]),
                ]);

            return back()->with('success', 'Đã ghi nhận giao dịch '.$transaction->transaction_code.'. Khách còn thiếu '.$shortfall
                .' VND tiền cọc nên đặt phòng vẫn ở trạng thái "Chờ đặt cọc".');
        }

        try {
            if (! empty($booking->user?->email)) {
                Mail::to($booking->user->email)->send(new PaymentConfirmedMail($payment->loadMissing(['booking.user', 'booking.room'])));
            }
        } catch (\Throwable $e) {
            report($e);
        }

        notifyUser($booking->user, 'Thanh toán đã được xác nhận', 'Khoản thanh toán #'.$payment->transaction_code.' đã được xác nhận.', 'success', [
            'payment_id' => $payment->id,
            'booking_id' => $payment->booking_id,
            'url' => route('guest.payments.show', ['payment' => $payment->id]),
        ]);

        return back()->with('success', 'Đã xác nhận thanh toán. Đặt phòng chuyển sang "Đã xác nhận".');
    }
}

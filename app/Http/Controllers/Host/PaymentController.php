<?php

namespace App\Http\Controllers\Host;

use App\Enums\PaymentStatus;
use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Services\DepositPaymentService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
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
        ]);

        $expiredCount = Cache::add('payments:expiry-ran', true, now()->addMinutes(5))
            ? $this->depositPaymentService->expireOverduePayments()
            : 0;

        $payments = Payment::with([
            'transactions',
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
            ->latest()
            ->paginate(15)
            ->withQueryString();

        return view('host.payments.index', [
            'payments' => $payments,
            'expiredCount' => $expiredCount,
            'statusOptions' => PaymentStatus::options(),
        ]);
    }

    public function show(Payment $payment)
    {
        $payment->load([
            'booking.user',
            'booking.room',
            'booking.roomType',
            'transactions.recordedBy',
        ]);

        return view(
            'host.payments.show',
            compact('payment')
        );
    }
}

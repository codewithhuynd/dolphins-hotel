<?php

namespace App\Http\Controllers\Guest;

use App\Http\Controllers\Controller;
use App\Models\Payment;
use Illuminate\Support\Facades\Auth;

class PaymentController extends Controller
{
    public function show(Payment $payment)
    {
        $payment->loadMissing('booking');

        abort_if($payment->booking?->user_id !== Auth::id(), 403);

        return redirect()->route('guest.bookings.show', $payment->booking);
    }
}

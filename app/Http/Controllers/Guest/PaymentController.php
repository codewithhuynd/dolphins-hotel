<?php

namespace App\Http\Controllers\Guest;

use App\Enums\BookingStatus;
use App\Enums\PaymentStatus;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Controllers\ProofFileController;
use App\Models\Payment;
use App\Models\PaymentMethod;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

class PaymentController extends Controller
{
    public function show(Payment $payment)
    {
        $payment->load([
            'booking.user',
            'booking.room',
        ]);

        abort_if($payment->booking->user_id !== Auth::id(), 403);

        $paymentMethods = PaymentMethod::where('is_active', true)
            ->orderBy('type')
            ->get();

        return view('guest.payments.show', compact('payment', 'paymentMethods'));
    }

    public function uploadProof(Request $request, Payment $payment)
    {
        abort_if($payment->booking->user_id !== Auth::id(), 403);

        if (! $payment->canReceiveProof() || $payment->booking->hasStatus(BookingStatus::Cancelled)) {
            return back()->with('error', 'Khoản thanh toán này không còn nhận minh chứng.');
        }

        $request->validate([
            'payment_method_id' => [
                'required',
                Rule::exists('payment_methods', 'id')->where('is_active', true),
            ],
        ], [
            'payment_method_id.required' => 'Vui lòng chọn phương thức thanh toán.',
            'payment_method_id.exists' => 'Phương thức thanh toán không hợp lệ hoặc đã ngừng sử dụng.',
        ]);

        $paymentMethod = PaymentMethod::findOrFail($request->payment_method_id);
        $isCash = $paymentMethod->type === 'cash';

        $request->validate([
            'proof_image' => [$isCash ? 'nullable' : 'required', 'image', 'max:2048'],
        ], [
            'proof_image.required' => 'Vui lòng tải lên ảnh minh chứng chuyển khoản.',
            'proof_image.image' => 'Minh chứng phải là file ảnh.',
            'proof_image.max' => 'Ảnh minh chứng không được vượt quá 2MB.',
        ]);

        ProofFileController::delete($payment->proof_image);

        $path = $request->hasFile('proof_image')
            ? $request->file('proof_image')->store('payment_proofs', ProofFileController::DISK)
            : null;

        $payment->update([
            'proof_image' => $path,
            'payment_method' => $paymentMethod->paymentColumnValue(),
            'status' => $isCash ? PaymentStatus::PendingCash->value : PaymentStatus::Pending->value,
        ]);

        notifyRole(UserRole::staffValues(), 'Minh chứng thanh toán mới', 'Khách '.Auth::user()->full_name.' đã gửi minh chứng cho khoản '.mb_strtolower($payment->displayTypeLabel()).' #'.$payment->transaction_code.'.', 'info', [
            'payment_id' => $payment->id,
            'booking_id' => $payment->booking_id,
            'url' => route('host.payments.index'),
        ]);

        return redirect()
            ->route('guest.bookings.index')
            ->with('success', 'Đã gửi minh chứng thanh toán.');
    }
}

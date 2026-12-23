<?php

namespace App\Http\Controllers;

use App\Services\VnpayService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class VnpayController extends Controller
{
    public function return(Request $request, VnpayService $vnpay)
    {
        $result = $vnpay->handleResult($request->query());
        $payment = $result['payment'];
        $user = $request->user();

        $booking = $result['booking'] && $user && ($user->isStaff() || $user->id === $result['booking']->user_id)
            ? $result['booking']
            : null;

        return view('payments.vnpay-result', [
            'result' => $result,
            'booking' => $booking?->loadMissing(['roomType', 'room', 'depositPayment.transactions', 'transactions']),
            'canRetry' => ! $result['paid'] && $payment?->fresh()?->isHoldValid(),
            'responseCode' => (string) $request->query('vnp_ResponseCode', ''),
        ]);
    }

    public function ipn(Request $request, VnpayService $vnpay): JsonResponse
    {
        $result = $vnpay->handleResult($request->query());

        $message = match ($result['code']) {
            VnpayService::RESULT_SUCCESS => 'Confirm Success',
            VnpayService::RESULT_NOT_FOUND => 'Order not found',
            VnpayService::RESULT_ALREADY_CONFIRMED => 'Order already confirmed',
            VnpayService::RESULT_INVALID_AMOUNT => 'Invalid amount',
            VnpayService::RESULT_INVALID_SIGNATURE => 'Invalid signature',
            default => 'Unknow error',
        };

        return response()->json(['RspCode' => $result['code'], 'Message' => $message]);
    }
}

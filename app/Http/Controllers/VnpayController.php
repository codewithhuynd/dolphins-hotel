<?php

namespace App\Http\Controllers;

use App\Services\VnpayService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class VnpayController extends Controller
{
    /**
     * Return URL: trình duyệt của khách được VNPay chuyển về đây sau khi thanh toán.
     * Chạy trên máy cá nhân (localhost) thì chỉ có Return URL; IPN chỉ tới được khi ứng dụng có địa chỉ công khai.
     * Vì vậy Return URL cũng ghi nhận kết quả (dùng chung handleResult, lặp lại không tạo giao dịch trùng).
     */
    public function return(Request $request, VnpayService $vnpay)
    {
        $result = $vnpay->handleResult($request->query());
        $payment = $result['payment'];
        $user = $request->user();

        // Chi tiết đơn chỉ hiện cho chủ đơn hoặc nhân viên; người khác chỉ thấy kết quả.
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

    /**
     * IPN: VNPay gọi máy chủ-máy chủ (không đăng nhập, không CSRF). Trả JSON theo đặc tả VNPay.
     */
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

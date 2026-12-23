<?php

namespace App\Http\Controllers\Guest;

use App\Enums\BookingStatus;
use App\Enums\PaymentStatus;
use App\Enums\UserRole;
use App\Exceptions\CancellationRejectedException;
use App\Exceptions\RoomUnavailableException;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreBookingRequest;
use App\Models\Booking;
use App\Models\BookingCancellation;
use App\Models\Payment;
use App\Models\RoomType;
use App\Services\BookingCancellationService;
use App\Services\BookingPlacementService;
use App\Services\VnpayService;
use App\Support\BookingQuote;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

class BookingController extends Controller
{
    public function index(Request $request)
    {
        try {
            $bookings = Booking::with([
                'room',
                'roomType',
                'depositPayment.transactions',
                'cancellation',
                'review',
            ])
                ->where('user_id', Auth::id())
                ->latest()
                ->get();
        } catch (\Throwable $exception) {
            return $this->loadFailed($request, $exception);
        }

        return view('guest.bookings.index', compact('bookings'));
    }

    public function show(Request $request, Booking $booking)
    {
        $this->ensureOwnBooking($booking);

        try {
            $booking->load([
                'room',
                'roomType',
                'depositPayment.transactions',
                'transactions',
                'cancellation',
                'review',
            ]);

            $liveVersion = $booking->liveVersion();
        } catch (\Throwable $exception) {
            return $this->loadFailed($request, $exception);
        }

        return view('guest.bookings.show', compact('booking', 'liveVersion'));
    }

    public function status(Booking $booking)
    {
        $this->ensureOwnBooking($booking);

        return response()->json([
            'version' => $booking->liveVersion(),
            'status' => $booking->status,
            'status_label' => $booking->displayStatusLabel(),
        ]);
    }

    public function create(Request $request, RoomType $roomType)
    {
        if (! $roomType->is_active || $roomType->sellableRoomCount() === 0) {
            return redirect()
                ->route('room-types.show', $roomType)
                ->with('error', 'Loại phòng này tạm ngừng nhận đặt phòng.');
        }

        return view('guest.bookings.create', [
            'roomType' => $roomType->load(['mainImage', 'images']),
            'checkIn' => $request->query('check_in'),
            'checkOut' => $request->query('check_out'),
            'depositPercent' => (float) getSetting('deposit_percent', 30),
        ]);
    }

    public function store(StoreBookingRequest $request, RoomType $roomType, BookingPlacementService $placement, VnpayService $vnpay)
    {
        $validated = $request->validated();
        $action = $request->input('action');
        $backToForm = redirect()->route('guest.bookings.create', [
            'roomType' => $roomType,
            'check_in' => $validated['check_in_date'],
            'check_out' => $validated['check_out_date'],
        ]);

        if ($action === 'edit') {
            return $backToForm->withInput();
        }

        if ($reason = $roomType->unavailableReason($validated['check_in_date'], $validated['check_out_date'], (int) $validated['guest_count'])) {
            return $backToForm->withInput()->withErrors(['room' => $reason]);
        }

        if ($action !== 'confirm') {
            return view('guest.bookings.review', [
                'roomType' => $roomType,
                'data' => $validated,
                'quote' => BookingQuote::make($roomType, $validated['check_in_date'], $validated['check_out_date']),
            ]);
        }

        try {
            // Giữ chỗ: tạo đơn "Chờ đặt cọc" (chưa xếp phòng) + khoản cọc có hạn thanh toán, rồi chuyển sang VNPay.
            $booking = $placement->placeForType($roomType, $validated, [
                'user_id' => Auth::id(),
                'status' => BookingStatus::AwaitingDeposit->value,
            ], fn (Booking $booking) => Payment::create([
                'booking_id' => $booking->id,
                'transaction_code' => Payment::generateCode(),
                'amount' => $booking->deposit_amount,
                'status' => PaymentStatus::Unpaid->value,
                'deposit_deadline' => now()->addMinutes((int) config('hotel.online_payment_hold_minutes', 15)),
            ]));

            $paymentUrl = $vnpay->createPaymentUrl($booking->depositPayment()->firstOrFail(), $request->ip());
        } catch (RoomUnavailableException $exception) {
            return $backToForm->withInput()->withErrors(['room' => $exception->getMessage()]);
        } catch (\Throwable $exception) {
            Log::error('Tạo đặt phòng thất bại.', ['room_type_id' => $roomType->id, 'user_id' => Auth::id(), 'exception' => $exception]);

            if (isset($booking)) {
                return redirect()->route('guest.bookings.show', $booking)
                    ->with('error', 'Đã giữ phòng cho đơn '.$booking->booking_code.' nhưng chưa mở được cổng VNPay. Vui lòng bấm "Thanh toán lại".');
            }

            return $backToForm->withInput()
                ->withErrors(['room' => 'Đặt phòng thất bại do lỗi hệ thống. Chưa có đặt phòng nào được tạo, vui lòng thử lại.']);
        }

        return redirect()->away($paymentUrl);
    }

    /** "Thanh toán lại": tạo URL VNPay mới (vnp_TxnRef mới) khi đơn còn trong thời gian giữ phòng. */
    public function pay(Request $request, Booking $booking, VnpayService $vnpay)
    {
        $this->ensureOwnBooking($booking);

        $payment = $booking->depositPayment;

        if (! $payment?->isHoldValid()) {
            return redirect()->route('guest.bookings.show', $booking)
                ->with('error', $booking->hasStatus(BookingStatus::AwaitingDeposit)
                    ? 'Đã hết thời gian giữ phòng để thanh toán cọc cho đơn '.$booking->booking_code.'.'
                    : 'Đơn '.$booking->booking_code.' không còn khoản cọc cần thanh toán.');
        }

        return redirect()->away($vnpay->createPaymentUrl($payment, $request->ip()));
    }

    public function showCancelForm(Booking $booking)
    {
        $this->ensureOwnBooking($booking);

        if ($reason = $booking->cancellationBlockReason()) {
            return redirect()->route('guest.bookings.index')->with('error', $reason);
        }

        $booking->load(['room', 'roomType', 'depositPayment', 'cancellation']);

        return view('guest.bookings.cancel', compact('booking'));
    }

    public function cancel(Request $request, Booking $booking, BookingCancellationService $cancellations)
    {
        $this->ensureOwnBooking($booking);

        if ($blockReason = $booking->cancellationBlockReason()) {
            return redirect()->route('guest.bookings.index')->with('error', $blockReason);
        }

        $settlement = $booking->cancellationSettlement(byHotel: false);
        $needsRefund = $settlement['refund'] > 0;

        $rules = [
            'reason' => ['required', 'string', 'min:10', 'max:1000', 'regex:/^[\pL\pN\s.,;:!?()\-\/]+$/u'],
        ];

        if ($needsRefund) {
            $rules += self::bankRules();
        }

        $validated = $request->validate($rules, [
            'reason.required' => 'Vui lòng nhập lý do hủy phòng.',
            'reason.string' => 'Lý do hủy phải là văn bản hợp lệ.',
            'reason.min' => 'Lý do hủy phải có ít nhất 10 ký tự.',
            'reason.max' => 'Lý do hủy không được vượt quá 1000 ký tự.',
            'reason.regex' => 'Lý do hủy chỉ được chứa chữ, số và các ký tự cơ bản như dấu câu, dấu chấm, dấu gạch.',
        ] + self::bankMessages());

        try {
            $cancellation = $cancellations->cancel(
                $booking,
                byHotel: false,
                userId: Auth::id(),
                reason: $validated['reason'],
                bank: $needsRefund ? $validated : null,
            );
        } catch (CancellationRejectedException $exception) {
            return redirect()->route('guest.bookings.index')->with('error', $exception->getMessage());
        } catch (\Throwable $exception) {
            Log::error('Khách huỷ đặt phòng thất bại.', ['booking_id' => $booking->id, 'user_id' => Auth::id(), 'exception' => $exception]);

            return back()->withInput()->with('error', 'Hủy đặt phòng thất bại do lỗi hệ thống. Đặt phòng vẫn giữ nguyên trạng thái, vui lòng thử lại.');
        }

        notifyRole(UserRole::staffValues(), 'Booking bị hủy', 'Khách '.Auth::user()->full_name.' đã hủy booking #'.$booking->booking_code.'.'
            .($cancellation->refund_amount > 0 ? ' Cần hoàn '.number_format((float) $cancellation->refund_amount, 0, ',', '.').' VND.' : ''), 'warning', [
                'booking_id' => $booking->id,
                'booking_code' => $booking->booking_code,
                'url' => route('host.bookings.show', $booking),
            ]);

        return redirect()
            ->route('guest.bookings.index')
            ->with('success', 'Đã hủy đặt phòng '.$booking->booking_code.' thành công.'
                .($cancellation->forfeited_amount > 0
                    ? ' Do hủy trong vòng '.config('hotel.free_cancellation_days', 3).' ngày trước ngày nhận phòng, khách sạn giữ lại '
                        .number_format((float) $cancellation->forfeited_amount, 0, ',', '.').' VND tiền cọc theo chính sách.'
                    : '')
                .($cancellation->refund_amount > 0
                    ? ' Khách sạn sẽ hoàn '.number_format((float) $cancellation->refund_amount, 0, ',', '.').' VND vào tài khoản bạn đã cung cấp.'
                    : ''));
    }

    public function submitRefundBank(Request $request, Booking $booking)
    {
        $this->ensureOwnBooking($booking);

        $cancellation = $booking->cancellation;

        if (! $cancellation) {
            return back()->with('error', 'Booking chưa có thông tin hủy.');
        }

        if ($cancellation->refund_completed) {
            return back()->with('error', 'Đã hoàn tiền xong cho booking này.');
        }

        if ((float) $cancellation->refund_amount <= 0) {
            return back()->with('error', 'Booking này không có khoản tiền nào cần hoàn.');
        }

        if ($cancellation->cancelled_by_type === BookingCancellation::BY_GUEST) {
            return back()->with('error', 'Bạn đã cung cấp tài khoản nhận hoàn tiền khi hủy. Cần đổi tài khoản vui lòng liên hệ khách sạn.');
        }

        if ($cancellation->refundedAmount() > 0) {
            return back()->with('error', 'Khách sạn đã bắt đầu hoàn tiền, không thể đổi tài khoản nhận tiền. Vui lòng liên hệ khách sạn.');
        }

        $validated = $request->validate(self::bankRules(), self::bankMessages());

        $cancellation->update([
            'bank_name' => $validated['bank_name'],
            'bank_account_number' => $validated['bank_account_number'],
            'bank_account_name' => $validated['bank_account_name'],
            'refund_info_submitted_at' => now(),
        ]);

        notifyRole(UserRole::staffValues(), 'Khách đã gửi tài khoản nhận hoàn tiền', 'Booking #'.$booking->booking_code.' đã có tài khoản nhận hoàn tiền.', 'info', [
            'booking_id' => $booking->id,
            'booking_code' => $booking->booking_code,
            'url' => route('host.refunds.show', $booking),
        ]);

        return back()->with('success', 'Đã cập nhật thông tin nhận hoàn tiền.');
    }

    private static function bankRules(): array
    {
        return [
            'bank_name' => ['required', 'string', 'min:3', 'max:255', 'regex:/^[\pL\pN\s\-\.\/()]+$/u'],
            'bank_account_number' => ['required', 'string', 'min:6', 'max:30', 'regex:/^[0-9A-Za-z\-\/]+$/u'],
            'bank_account_name' => ['required', 'string', 'min:5', 'max:255', 'regex:/^[\pL\s\.\'-]+$/u'],
        ];
    }

    private static function bankMessages(): array
    {
        return [
            'bank_name.required' => 'Vui lòng nhập tên ngân hàng nhận hoàn tiền.',
            'bank_name.string' => 'Tên ngân hàng phải là chuỗi văn bản hợp lệ.',
            'bank_name.min' => 'Tên ngân hàng phải có ít nhất 3 ký tự.',
            'bank_name.max' => 'Tên ngân hàng không được vượt quá 255 ký tự.',
            'bank_name.regex' => 'Tên ngân hàng chỉ được chứa chữ, số, khoảng trắng và các ký tự - . / ().',
            'bank_account_number.required' => 'Vui lòng nhập số tài khoản ngân hàng.',
            'bank_account_number.string' => 'Số tài khoản phải là chuỗi văn bản hợp lệ.',
            'bank_account_number.min' => 'Số tài khoản phải có ít nhất 6 ký tự.',
            'bank_account_number.max' => 'Số tài khoản không được vượt quá 30 ký tự.',
            'bank_account_number.regex' => 'Số tài khoản chỉ được chứa chữ số, chữ cái và các ký tự - /.',
            'bank_account_name.required' => 'Vui lòng nhập tên chủ tài khoản.',
            'bank_account_name.string' => 'Tên chủ tài khoản phải là chuỗi văn bản hợp lệ.',
            'bank_account_name.min' => 'Tên chủ tài khoản phải có ít nhất 5 ký tự.',
            'bank_account_name.max' => 'Tên chủ tài khoản không được vượt quá 255 ký tự.',
            'bank_account_name.regex' => 'Tên chủ tài khoản chỉ được chứa chữ cái, khoảng trắng, dấu chấm, dấu gạch và dấu nháy đơn.',
        ];
    }

    private function ensureOwnBooking(Booking $booking): void
    {
        abort_if($booking->user_id !== Auth::id(), 403, 'Bạn không có quyền xem phiếu đặt phòng này vì nó không thuộc tài khoản của bạn.');
    }

    private function loadFailed(Request $request, \Throwable $exception)
    {
        Log::error('Không tải được thông tin đặt phòng.', ['user_id' => Auth::id(), 'url' => $request->fullUrl(), 'exception' => $exception]);

        return response()->view('errors.booking-load-failed', [
            'retryUrl' => $request->fullUrl(),
            'backUrl' => route('home'),
        ], 503);
    }
}

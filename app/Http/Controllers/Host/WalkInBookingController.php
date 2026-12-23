<?php

namespace App\Http\Controllers\Host;

use App\Enums\BookingStatus;
use App\Enums\PaymentStatus;
use App\Enums\UserRole;
use App\Exceptions\RoomUnavailableException;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreWalkInBookingRequest;
use App\Models\Booking;
use App\Models\Payment;
use App\Models\PaymentTransaction;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\User;
use App\Services\BookingConfirmationMailer;
use App\Services\BookingPlacementService;
use App\Support\BookingQuote;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;

class WalkInBookingController extends Controller
{
    public function create(Request $request)
    {
        $maxCapacity = (int) RoomType::active()->max('capacity');
        $searched = $request->filled('check_in') || $request->filled('check_out');

        if ($searched) {
            $validator = Validator::make($request->only(['check_in', 'check_out', 'guests']), [
                'check_in' => ['required', 'date', 'after_or_equal:today'],
                'check_out' => ['required', 'date', 'after:check_in'],
                'guests' => ['required', 'integer', 'min:1'],
            ], [
                'check_in.required' => 'Vui lòng nhập ngày nhận phòng.',
                'check_in.date' => 'Ngày nhận phòng không đúng định dạng.',
                'check_in.after_or_equal' => 'Ngày nhận phòng không được trước ngày hôm nay.',
                'check_out.required' => 'Vui lòng nhập ngày trả phòng.',
                'check_out.date' => 'Ngày trả phòng không đúng định dạng.',
                'check_out.after' => 'Thời gian lưu trú không hợp lệ: ngày trả phòng phải sau ngày nhận phòng.',
                'guests.required' => 'Vui lòng nhập số lượng khách.',
                'guests.integer' => 'Số lượng khách phải là số nguyên.',
                'guests.min' => 'Số lượng khách tối thiểu là 1.',
            ]);

            if ($validator->fails()) {
                return redirect()->route('host.bookings.create')->withErrors($validator)->withInput();
            }
        }

        $checkIn = $searched ? $request->query('check_in') : null;
        $checkOut = $searched ? $request->query('check_out') : null;
        $guests = $searched ? (int) $request->query('guests') : null;

        // Loại phòng còn chỗ + danh sách phòng trống cụ thể (mã, tầng, ghi chú) của từng loại.
        $roomTypes = $searched
            ? RoomType::query()->active()->where('capacity', '>=', $guests)->orderBy('price')->get()
                ->map(fn (RoomType $type) => [
                    'type' => $type,
                    'available' => $type->availableCount($checkIn, $checkOut),
                    'rooms' => $type->freeRooms($checkIn, $checkOut),
                ])
                ->filter(fn (array $item) => $item['available'] > 0 && $item['rooms']->isNotEmpty())
                ->values()
            : collect();

        $nights = $searched ? (int) Carbon::parse($checkIn)->diffInDays(Carbon::parse($checkOut)) : 0;

        return view('host.bookings.create', [
            'searched' => $searched,
            'checkIn' => $checkIn,
            'checkOut' => $checkOut,
            'guests' => $guests,
            'nights' => $nights,
            'roomTypes' => $roomTypes,
            'maxCapacity' => $maxCapacity,
            'depositPercent' => (float) getSetting('deposit_percent', 30),
        ]);
    }

    public function store(StoreWalkInBookingRequest $request, BookingPlacementService $placement, BookingConfirmationMailer $mailer)
    {
        $validated = $request->validated();
        $room = Room::with('roomType')->findOrFail($validated['room_id']);

        $backToForm = redirect()->route('host.bookings.create', [
            'check_in' => $validated['check_in_date'],
            'check_out' => $validated['check_out_date'],
            'guests' => $validated['guest_count'],
        ]);

        if ($request->input('action') === 'edit') {
            return $backToForm->withInput();
        }

        if ($reason = $room->roomType->unavailableReason($validated['check_in_date'], $validated['check_out_date'], (int) $validated['guest_count'])
            ?? $room->unavailableReason($validated['check_in_date'], $validated['check_out_date'])) {
            return $backToForm->withInput()->withErrors(['room_id' => $reason]);
        }

        $customerAccount = $this->findCustomerAccount($validated['contact_email']);

        if ($request->input('action') !== 'confirm') {
            return view('host.bookings.walk-in-review', [
                'room' => $room,
                'data' => $validated,
                'quote' => BookingQuote::make($room, $validated['check_in_date'], $validated['check_out_date']),
                'customerAccount' => $customerAccount,
            ]);
        }

        $depositPaid = $validated['deposit_paid'];
        $deadlineHours = (int) $validated['deposit_deadline_hours'];

        try {
            $booking = $placement->placeInRoom($room, $validated, [
                'user_id' => $customerAccount?->id,
                'source' => Booking::SOURCE_WALK_IN,
                'created_by_user_id' => Auth::id(),
                'confirmed_at' => now(),
                'confirmed_by_user_id' => Auth::id(),
                'assigned_at' => now(),
                'assigned_by_user_id' => Auth::id(),
                'status' => $depositPaid
                    ? BookingStatus::Confirmed->value
                    : BookingStatus::AwaitingDeposit->value,
            ], function (Booking $booking) use ($depositPaid, $deadlineHours) {
                $this->createDepositPayment($booking, $depositPaid, $deadlineHours);

                $booking->roomAssignments()->create([
                    'room_id' => $booking->room_id,
                    'note' => 'Xếp phòng khi tiếp nhận đặt phòng tại quầy.',
                    'assigned_by_user_id' => Auth::id(),
                    'assigned_at' => $booking->assigned_at,
                ]);
            });
        } catch (RoomUnavailableException $exception) {
            return $backToForm->withInput()->withErrors(['room_id' => $exception->getMessage()]);
        } catch (\Throwable $exception) {
            Log::error('Tạo đặt phòng trực tiếp thất bại.', ['room_id' => $room->id, 'staff_id' => Auth::id(), 'exception' => $exception]);

            return $backToForm->withInput()
                ->withErrors(['room_id' => 'Tạo đặt phòng thất bại do lỗi hệ thống. Chưa có dữ liệu nào được lưu, vui lòng thử lại.']);
        }

        notifyUser($customerAccount, 'Khách sạn đã tạo đặt phòng cho bạn', 'Lễ tân đã tạo booking #'.$booking->booking_code.' theo yêu cầu của bạn.', 'info', [
            'booking_id' => $booking->id,
            'booking_code' => $booking->booking_code,
            'url' => route('guest.bookings.show', $booking),
        ]);

        $booking->load(['user', 'room']);
        $mailSent = $mailer->send($booking, $booking->depositPayment()->firstOrFail());

        $mailNote = match (true) {
            $mailSent => ' Đã gửi email xác nhận cho khách.',
            filled($booking->user?->email ?? $booking->contact_email) => ' Lưu ý: chưa gửi được email cho khách.',
            default => '',
        };

        return redirect()
            ->route('host.bookings.show', $booking)
            ->with('success', "Tạo đặt phòng thành công! Mã đặt phòng: {$booking->booking_code}. "
                .'Trạng thái: '.$booking->displayStatusLabel().'. Hãy thông báo mã này cho khách'
                .' (khách tra cứu đơn tại trang "Tra cứu đặt phòng" bằng mã + số điện thoại).'.$mailNote);
    }

    private function findCustomerAccount(?string $email): ?User
    {
        if (blank($email)) {
            return null;
        }

        return User::query()
            ->where('email', $email)
            ->where('role', UserRole::Guest->value)
            ->first();
    }

    private function createDepositPayment(Booking $booking, bool $paid, int $deadlineHours): void
    {
        $payment = Payment::create([
            'booking_id' => $booking->id,
            'transaction_code' => Payment::generateCode(),
            'amount' => $booking->deposit_amount,
            'status' => PaymentStatus::Unpaid->value,
            'deposit_deadline' => $paid ? null : now()->addHours($deadlineHours),
        ]);

        if (! $paid) {
            return;
        }

        // Khách nộp đủ cọc ngay tại quầy: ghi giao dịch tiền mặt rồi đánh dấu khoản cọc đã thanh toán.
        $payment->transactions()->create([
            'transaction_code' => PaymentTransaction::generateCode(),
            'booking_id' => $booking->id,
            'amount' => $payment->amount,
            'method' => PaymentTransaction::METHOD_CASH,
            'status' => PaymentTransaction::STATUS_SUCCESS,
            'note' => 'Thu tiền cọc tại quầy khi tạo đặt phòng.',
            'recorded_by_user_id' => Auth::id(),
            'recorded_at' => now(),
        ]);

        $payment->update(['status' => PaymentStatus::Paid->value, 'paid_at' => now()]);
    }
}

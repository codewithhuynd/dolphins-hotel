<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\PaymentMethod;
use Illuminate\Http\Request;

class BookingLookupController extends Controller
{
    public function show(Request $request)
    {
        $booking = null;

        if ($bookingId = session('booking_lookup_id')) {
            $booking = Booking::with(['room', 'depositPayment', 'finalPayment'])->find($bookingId);
        }

        return view('booking-lookup', [
            'booking' => $booking,
            'bankMethods' => $booking ? PaymentMethod::where('is_active', true)->where('type', 'bank_transfer')->get() : collect(),
            'prefillCode' => strtoupper(trim((string) $request->query('code'))),
        ]);
    }

    public function search(Request $request)
    {
        $data = $request->validate([
            'booking_code' => ['required', 'string', 'max:30'],
            'phone' => ['required', 'string', 'max:20'],
        ], [
            'booking_code.required' => 'Vui lòng nhập mã đặt phòng.',
            'booking_code.max' => 'Mã đặt phòng không hợp lệ.',
            'phone.required' => 'Vui lòng nhập số điện thoại đã dùng khi đặt phòng.',
            'phone.max' => 'Số điện thoại không hợp lệ.',
        ]);

        $booking = Booking::where('booking_code', strtoupper(trim($data['booking_code'])))->first();

        if (! $booking || self::normalizePhone($booking->contact_phone) !== self::normalizePhone($data['phone'])) {
            return back()->withInput()->withErrors([
                'booking_code' => 'Không tìm thấy đặt phòng khớp với mã và số điện thoại đã nhập. Vui lòng kiểm tra lại.',
            ]);
        }

        return redirect()->route('booking-lookup.show')->with('booking_lookup_id', $booking->id);
    }

    public static function normalizePhone(?string $phone): string
    {
        $digits = preg_replace('/\D/', '', (string) $phone);

        if (str_starts_with($digits, '84') && strlen($digits) >= 11) {
            $digits = '0'.substr($digits, 2);
        }

        return $digits;
    }
}

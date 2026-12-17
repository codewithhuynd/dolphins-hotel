<?php

namespace App\Http\Controllers\Host;

use App\Enums\BookingStatus;
use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\BookingCharge;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class BookingChargeController extends Controller
{
    public function store(Request $request, Booking $booking)
    {
        if (! $booking->hasStatus(BookingStatus::CheckedIn)) {
            return back()->with('error', 'Chỉ thêm dịch vụ phát sinh khi khách đang lưu trú.');
        }

        $request->merge(['unit_price' => preg_replace('/[\s.,]/', '', (string) $request->input('unit_price'))]);

        $validated = $request->validateWithBag('charge', [
            'description' => ['required', 'string', 'max:150'],
            'quantity' => ['required', 'integer', 'min:1', 'max:1000'],
            'unit_price' => ['required', 'integer', 'min:1000', 'max:100000000'],
            'note' => ['nullable', 'string', 'max:255'],
        ], [
            'description.required' => 'Vui lòng nhập tên dịch vụ.',
            'description.max' => 'Tên dịch vụ tối đa 150 ký tự.',
            'quantity.required' => 'Vui lòng nhập số lượng.',
            'quantity.integer' => 'Số lượng phải là số nguyên.',
            'quantity.min' => 'Số lượng tối thiểu là 1.',
            'quantity.max' => 'Số lượng tối đa là 1000.',
            'unit_price.required' => 'Vui lòng nhập đơn giá.',
            'unit_price.integer' => 'Đơn giá không hợp lệ (chỉ gồm chữ số).',
            'unit_price.min' => 'Đơn giá tối thiểu là 1.000 VND.',
            'unit_price.max' => 'Đơn giá tối đa là 100.000.000 VND.',
            'note.max' => 'Ghi chú tối đa 255 ký tự.',
        ]);

        $charge = DB::transaction(function () use ($booking, $validated) {
            $booking = Booking::query()->whereKey($booking->id)->lockForUpdate()->firstOrFail();

            if (! $booking->hasStatus(BookingStatus::CheckedIn)) {
                return null;
            }

            $charge = $booking->charges()->create([
                'description' => trim($validated['description']),
                'quantity' => (int) $validated['quantity'],
                'unit_price' => (int) $validated['unit_price'],
                'amount' => (int) $validated['quantity'] * (int) $validated['unit_price'],
                'note' => $validated['note'] ?? null,
                'created_by_user_id' => Auth::id(),
            ]);

            $booking->refreshChargesTotal();

            return $charge;
        });

        if (! $charge) {
            return back()->with('error', 'Khách đã trả phòng, không thể thêm dịch vụ phát sinh.');
        }

        return back()->with('success', 'Đã thêm dịch vụ "'.$charge->description.'": '
            .number_format((float) $charge->amount, 0, ',', '.').' VND. Khách còn phải trả '
            .number_format($booking->fresh()->remainingToPay(), 0, ',', '.').' VND.');
    }

    public function destroy(Booking $booking, BookingCharge $charge)
    {
        abort_unless($charge->booking_id === $booking->id, 404);

        if (! $booking->hasStatus(BookingStatus::CheckedIn)) {
            return back()->with('error', 'Khách đã trả phòng, không thể xoá dịch vụ phát sinh.');
        }

        $error = DB::transaction(function () use ($booking, $charge) {
            $booking = Booking::query()->whereKey($booking->id)->lockForUpdate()->firstOrFail();

            if ($booking->paidAmount() > $booking->grandTotal() - (float) $charge->amount) {
                return 'Dịch vụ "'.$charge->description.'" đã được khách thanh toán, không thể xoá.';
            }

            $charge->delete();
            $booking->refreshChargesTotal();

            return null;
        });

        return $error
            ? back()->with('error', $error)
            : back()->with('success', 'Đã xoá dịch vụ "'.$charge->description.'".');
    }
}

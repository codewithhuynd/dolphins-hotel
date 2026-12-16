<?php

namespace App\Http\Controllers\Guest;

use App\Http\Controllers\Controller;
use App\Models\Room;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;

class RoomController extends Controller
{
    public function index(Request $request)
    {
        $maxCapacity = max(1, (int) Room::bookable()->max('capacity'));

        $validator = Validator::make($request->query(), [
            'check_in' => ['nullable', 'required_with:check_out', 'date', 'after_or_equal:today'],
            'check_out' => ['nullable', 'required_with:check_in', 'date', 'after:check_in'],
            'guests' => ['nullable', 'integer', 'min:1', 'max:'.$maxCapacity],
            'keyword' => ['nullable', 'string', 'max:100'],
        ], [
            'check_in.required_with' => 'Vui lòng chọn ngày nhận phòng.',
            'check_out.required_with' => 'Vui lòng chọn ngày trả phòng.',
            'check_in.date' => 'Ngày nhận phòng không hợp lệ.',
            'check_out.date' => 'Ngày trả phòng không hợp lệ.',
            'check_in.after_or_equal' => 'Ngày nhận phòng không được trước ngày hôm nay.',
            'check_out.after' => 'Khoảng thời gian lưu trú không hợp lệ: ngày trả phòng phải sau ngày nhận phòng.',
            'guests.integer' => 'Số lượng khách phải là số nguyên.',
            'guests.min' => 'Số lượng khách phải từ 1 người trở lên.',
            'guests.max' => 'Không có phòng nào chứa được quá :max khách. Vui lòng nhập số khách từ 1 đến :max.',
        ]);

        if ($validator->fails()) {
            return redirect()->route('rooms.index')->withErrors($validator)->withInput();
        }

        $criteria = $validator->validated();
        $checkIn = $criteria['check_in'] ?? null;
        $checkOut = $criteria['check_out'] ?? null;
        $nights = $checkIn && $checkOut ? Carbon::parse($checkIn)->diffInDays(Carbon::parse($checkOut)) : null;

        try {
            $query = Room::query()->with(['mainImage', 'images']);

            $checkIn && $checkOut
                ? $query->availableBetween($checkIn, $checkOut)
                : $query->bookable();

            $rooms = $query->filter($request->query())->paginate(9)->withQueryString();
            $searchFailed = false;
        } catch (\Throwable $exception) {
            Log::error('Tìm kiếm phòng thất bại.', ['exception' => $exception]);
            $rooms = new LengthAwarePaginator([], 0, 9);
            $searchFailed = true;
        }

        return view('guest.rooms.index', compact('rooms', 'checkIn', 'checkOut', 'nights', 'searchFailed', 'maxCapacity'));
    }

    public function show(Room $room)
    {
        $room->load([
            'images' => fn ($query) => $query->orderByDesc('is_main')->orderBy('id'),
            'mainImage',
        ]);

        $reviews = $room->reviews()
            ->visible()
            ->with('user:id,full_name')
            ->latest()
            ->paginate(5)
            ->withQueryString();

        $reviewStats = $room->reviews()
            ->visible()
            ->selectRaw('COUNT(*) as total, AVG(rating) as average')
            ->first();

        return view('guest.rooms.show', compact('room', 'reviews', 'reviewStats'));
    }
}

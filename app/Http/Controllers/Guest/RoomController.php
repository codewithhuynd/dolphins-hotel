<?php

namespace App\Http\Controllers\Guest;

use App\Http\Controllers\Controller;
use App\Models\Room;
use App\Models\RoomType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;

/**
 * MH01–MH03: khách tìm và xem LOẠI PHÒNG (không thấy mã phòng cụ thể).
 */
class RoomController extends Controller
{
    public function index(Request $request)
    {
        $maxCapacity = max(1, (int) RoomType::active()->max('capacity'));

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
            'guests.max' => 'Không có loại phòng nào chứa được quá :max khách. Vui lòng nhập số khách từ 1 đến :max.',
        ]);

        if ($validator->fails()) {
            return redirect()->route('rooms.index')->withErrors($validator)->withInput();
        }

        $criteria = $validator->validated();
        $checkIn = $criteria['check_in'] ?? null;
        $checkOut = $criteria['check_out'] ?? null;
        $nights = $checkIn && $checkOut ? (int) Carbon::parse($checkIn)->diffInDays(Carbon::parse($checkOut)) : null;

        try {
            $roomTypes = self::search($request->query(), $checkIn, $checkOut);
            $searchFailed = false;
        } catch (\Throwable $exception) {
            Log::error('Tìm kiếm loại phòng thất bại.', ['exception' => $exception]);
            $roomTypes = collect();
            $searchFailed = true;
        }

        return view('guest.rooms.index', compact('roomTypes', 'checkIn', 'checkOut', 'nights', 'searchFailed', 'maxCapacity'));
    }

    /**
     * Danh sách loại phòng đang nhận đặt, lọc theo tiêu chí; khi có ngày thì kèm "Còn N phòng" và chỉ giữ loại còn chỗ.
     */
    public static function search(array $filters, ?string $checkIn = null, ?string $checkOut = null): Collection
    {
        $query = RoomType::query()->active()->with(['mainImage', 'images'])->whereHas('rooms');

        $keyword = is_string($filters['keyword'] ?? null) ? trim($filters['keyword']) : '';

        if ($keyword !== '') {
            $query->where(fn (Builder $query) => $query->where('name', 'like', '%'.$keyword.'%')
                ->orWhere('description', 'like', '%'.$keyword.'%'));
        }

        match ($filters['price'] ?? null) {
            'low' => $query->where('price', '<', 500000),
            'medium' => $query->whereBetween('price', [500000, 1000000]),
            'high' => $query->where('price', '>', 1000000),
            default => null,
        };

        if (($guests = (int) ($filters['guests'] ?? 0)) > 0) {
            $query->where('capacity', '>=', $guests);
        }

        $sortPrice = $filters['sort_price'] ?? null;

        in_array($sortPrice, ['asc', 'desc'], true)
            ? $query->orderBy('price', $sortPrice)
            : (($filters['sort_time'] ?? null) === 'oldest' ? $query->oldest('id') : $query->orderBy('price'));

        $types = $query->get();

        if (! $checkIn || ! $checkOut) {
            return $types->each(fn (RoomType $type) => $type->setAttribute('available_count', $type->sellableRoomCount()))
                ->filter(fn (RoomType $type) => $type->available_count > 0)
                ->values();
        }

        return $types->each(fn (RoomType $type) => $type->setAttribute('available_count', $type->availableCount($checkIn, $checkOut)))
            ->filter(fn (RoomType $type) => $type->available_count > 0)
            ->values();
    }

    public function show(Request $request, RoomType $roomType)
    {
        abort_unless($roomType->is_active || $request->user()?->isStaff(), 404);

        $roomType->load(['images']);

        $checkIn = $request->query('check_in');
        $checkOut = $request->query('check_out');
        $availableCount = null;

        try {
            if ($checkIn && $checkOut && Carbon::parse($checkOut)->gt(Carbon::parse($checkIn))) {
                $availableCount = $roomType->availableCount($checkIn, $checkOut);
            }
        } catch (\Throwable) {
            $availableCount = null;
        }

        $reviews = $roomType->reviews()
            ->visible()
            ->with('user:id,full_name')
            ->latest()
            ->paginate(5)
            ->withQueryString();

        $reviewStats = $roomType->reviews()
            ->visible()
            ->selectRaw('COUNT(*) as total, AVG(rating) as average')
            ->first();

        return view('guest.room-types.show', [
            'roomType' => $roomType,
            'reviews' => $reviews,
            'reviewStats' => $reviewStats,
            'availableCount' => $availableCount,
            'sellableCount' => $roomType->sellableRoomCount(),
        ]);
    }

    /**
     * Đường dẫn cũ /rooms/{room}: chuyển sang trang loại phòng tương ứng.
     */
    public function legacyRoom(Room $room)
    {
        return redirect()->route('room-types.show', $room->room_type_id);
    }
}

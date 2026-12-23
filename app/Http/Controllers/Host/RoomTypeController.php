<?php

namespace App\Http\Controllers\Host;

use App\Enums\BookingStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\RoomTypeRequest;
use App\Models\RoomType;
use App\Models\RoomTypeImage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class RoomTypeController extends Controller
{
    public function index()
    {
        $roomTypes = RoomType::query()
            ->with('mainImage')
            ->withCount(['rooms', 'bookings as active_bookings_count' => fn ($query) => $query->whereIn('status', BookingStatus::activeValues())])
            ->orderBy('price')
            ->get();

        return view('host.room-types.index', compact('roomTypes'));
    }

    public function create()
    {
        return view('host.room-types.create');
    }

    public function store(RoomTypeRequest $request)
    {
        $validated = $request->validated();

        $roomType = DB::transaction(function () use ($validated, $request) {
            $roomType = RoomType::create(collect($validated)->except('images')->all());
            $this->storeImages($roomType, $request->file('images', []));

            return $roomType;
        });

        return redirect()->route('host.room-types.index')
            ->with('success', 'Đã thêm loại phòng '.$roomType->name.'.');
    }

    public function edit(RoomType $roomType)
    {
        $roomType->load(['images', 'rooms' => fn ($query) => $query->orderBy('floor')->orderBy('room_code')]);

        return view('host.room-types.edit', compact('roomType'));
    }

    public function update(RoomTypeRequest $request, RoomType $roomType)
    {
        $validated = $request->validated();

        if ((int) $validated['capacity'] < $roomType->capacity) {
            $tooBig = $roomType->bookings()
                ->whereIn('status', BookingStatus::activeValues())
                ->where('guest_count', '>', (int) $validated['capacity'])
                ->orderBy('check_in_date')
                ->first();

            if ($tooBig) {
                return back()->withInput()->withErrors(['capacity' => 'Không thể giảm sức chứa xuống '.$validated['capacity']
                    .' khách: đặt phòng '.$tooBig->booking_code.' ('.$tooBig->check_in_date->format('d/m/Y').') có '
                    .$tooBig->guest_count.' khách.']);
            }
        }

        DB::transaction(function () use ($roomType, $validated, $request) {
            $roomType->update(collect($validated)->except('images')->all());
            $this->storeImages($roomType, $request->file('images', []));
        });

        return redirect()->route('host.room-types.edit', $roomType)
            ->with('success', 'Đã cập nhật loại phòng '.$roomType->name.'. Giá mới chỉ áp dụng cho đơn đặt sau thời điểm này.');
    }

    public function destroy(RoomType $roomType)
    {
        if ($reason = $roomType->deletionBlockReason()) {
            return back()->with('error', $reason);
        }

        $paths = $roomType->images()->pluck('image_path');
        $roomType->delete();
        Storage::disk('public')->delete($paths->all());

        return redirect()->route('host.room-types.index')->with('success', 'Đã xóa loại phòng.');
    }

    public function storeImage(Request $request, RoomType $roomType)
    {
        $request->validate([
            'images' => ['required', 'array', 'max:10'],
            'images.*' => ['image', 'max:5120'],
        ], [
            'images.required' => 'Vui lòng chọn ít nhất một ảnh.',
            'images.max' => 'Mỗi lần chỉ tải tối đa 10 ảnh.',
            'images.*.image' => 'File tải lên phải là ảnh.',
            'images.*.max' => 'Mỗi ảnh không được vượt quá 5MB.',
        ]);

        $this->storeImages($roomType, $request->file('images'));

        return back()->with('success', 'Đã tải ảnh loại phòng lên.');
    }

    public function destroyImage(RoomTypeImage $image)
    {
        Storage::disk('public')->delete($image->image_path);

        $wasMain = $image->is_main;
        $typeId = $image->room_type_id;
        $image->delete();

        if ($wasMain) {
            RoomTypeImage::where('room_type_id', $typeId)->orderBy('id')->first()?->update(['is_main' => true]);
        }

        return back()->with('success', 'Đã xoá ảnh.');
    }

    public function setMainImage(RoomTypeImage $image)
    {
        DB::transaction(function () use ($image) {
            RoomTypeImage::where('room_type_id', $image->room_type_id)->update(['is_main' => false]);
            $image->update(['is_main' => true]);
        });

        return back()->with('success', 'Đã đặt làm ảnh đại diện của loại phòng.');
    }

    private function storeImages(RoomType $roomType, array $files): void
    {
        $needsMain = ! $roomType->images()->where('is_main', true)->exists();

        foreach ($files as $file) {
            $roomType->images()->create([
                'image_path' => $file->store('room-types', 'public'),
                'is_main' => $needsMain,
            ]);

            $needsMain = false;
        }
    }
}

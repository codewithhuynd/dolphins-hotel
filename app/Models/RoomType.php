<?php

namespace App\Models;

use App\Enums\BookingStatus;
use App\Enums\RoomStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

class RoomType extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'description',
        'price',
        'capacity',
        'is_active',
    ];

    protected $casts = [
        'price' => 'decimal:2',
        'capacity' => 'integer',
        'is_active' => 'boolean',
    ];

    public function rooms()
    {
        return $this->hasMany(Room::class);
    }

    public function bookings()
    {
        return $this->hasMany(Booking::class);
    }

    public function reviews()
    {
        return $this->hasMany(Review::class);
    }

    public function images()
    {
        return $this->hasMany(RoomTypeImage::class)->orderByDesc('is_main')->orderBy('id');
    }

    public function mainImage()
    {
        return $this->hasOne(RoomTypeImage::class)->where('is_main', true);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function priceValue(): float
    {
        return (float) $this->price;
    }

    /**
     * S = số phòng của loại không bảo trì (và chưa xóa mềm).
     */
    public function sellableRoomCount(): int
    {
        return $this->rooms()->where('status', '!=', RoomStatus::Maintenance->value)->count();
    }

    /**
     * QĐ03 - Số phòng còn trống của loại trong khoảng [checkIn, checkOut).
     *
     * Với mỗi đêm d trong khoảng, đếm số đơn chưa hủy của loại có check_in_date <= d < check_out_date.
     * Kết quả = S - max(số đơn theo đêm). Loại còn chỗ khi kết quả > 0.
     */
    public function availableCount(string $checkIn, string $checkOut, ?int $ignoreBookingId = null): int
    {
        $start = Carbon::parse($checkIn)->startOfDay();
        $end = Carbon::parse($checkOut)->startOfDay();

        if ($end->lte($start)) {
            return 0;
        }

        $bookings = $this->bookings()
            ->overlapping($start->toDateString(), $end->toDateString())
            ->when($ignoreBookingId, fn (Builder $query) => $query->whereKeyNot($ignoreBookingId))
            ->get(['id', 'check_in_date', 'check_out_date']);

        $peak = 0;

        for ($night = $start->copy(); $night->lt($end); $night->addDay()) {
            $count = $bookings->filter(fn (Booking $booking) => $booking->check_in_date->lte($night) && $booking->check_out_date->gt($night))->count();
            $peak = max($peak, $count);
        }

        return max($this->sellableRoomCount() - $peak, 0);
    }

    public function hasAvailability(string $checkIn, string $checkOut, ?int $ignoreBookingId = null): bool
    {
        return $this->availableCount($checkIn, $checkOut, $ignoreBookingId) > 0;
    }

    /**
     * Lý do không nhận thêm đơn mới cho loại phòng (null = đặt được).
     */
    public function unavailableReason(string $checkIn, string $checkOut, int $guestCount = 1): ?string
    {
        if (! $this->is_active) {
            return 'Loại phòng '.$this->name.' tạm ngừng nhận đặt phòng. Vui lòng chọn loại phòng khác.';
        }

        if ($guestCount > $this->capacity) {
            return 'Loại phòng '.$this->name.' chỉ chứa tối đa '.$this->capacity.' khách. Vui lòng chọn loại phòng khác.';
        }

        if (! $this->hasAvailability($checkIn, $checkOut)) {
            return 'Loại phòng '.$this->name.' đã hết phòng trong khoảng thời gian này. Vui lòng chọn ngày khác hoặc loại phòng khác.';
        }

        return null;
    }

    /**
     * Phòng cụ thể của loại còn trống liền suốt [checkIn, checkOut) (dùng cho đặt tại quầy).
     */
    public function freeRooms(string $checkIn, string $checkOut)
    {
        return $this->rooms()
            ->availableBetween($checkIn, $checkOut)
            ->orderBy('floor')
            ->orderBy('room_code')
            ->get();
    }

    /**
     * QĐ15 - Không cho xóa loại phòng còn phòng hoặc còn đơn chưa hoàn tất.
     */
    public function deletionBlockReason(): ?string
    {
        if ($this->rooms()->exists()) {
            return 'Không thể xóa loại phòng '.$this->name.' vì vẫn còn '.$this->rooms()->count().' phòng thuộc loại này. Vui lòng chuyển hoặc xóa các phòng trước.';
        }

        if ($this->bookings()->whereIn('status', BookingStatus::activeValues())->exists()) {
            return 'Không thể xóa loại phòng '.$this->name.' vì còn đơn đặt phòng chưa hoàn tất.';
        }

        if ($this->bookings()->withTrashed()->exists()) {
            return 'Loại phòng '.$this->name.' đã có lịch sử đặt phòng nên không thể xóa (cần giữ cho báo cáo). Hãy chuyển sang "Ngừng nhận đặt" thay vì xóa.';
        }

        return null;
    }
}

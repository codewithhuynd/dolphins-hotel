<?php

namespace App\Models;

use App\Enums\BookingStatus;
use App\Enums\RoomStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;

class Room extends Model
{
    use HasFactory;
    use SoftDeletes;

    protected $fillable = [
        'room_type_id',
        'room_code',
        'floor',
        'note',
        'status',
        'status_changed_at',
        'status_changed_by',
    ];

    protected $casts = [
        'status_changed_at' => 'datetime',
        'floor' => 'integer',
    ];

    public array $statusChangeContext = [];

    protected static function booted(): void
    {
        static::updating(function (Room $room) {
            if ($room->isDirty('status')) {
                $room->status_changed_at = Carbon::now();
                $room->status_changed_by = Auth::id();
            }
        });

        static::updated(function (Room $room) {
            if (! $room->wasChanged('status')) {
                return;
            }

            RoomStatusLog::create([
                'room_id' => $room->id,
                'from_status' => $room->getOriginal('status'),
                'to_status' => $room->status,
                'source' => $room->statusChangeContext['source'] ?? RoomStatusLog::SOURCE_MANUAL,
                'booking_id' => $room->statusChangeContext['booking_id'] ?? null,
                'note' => $room->statusChangeContext['note'] ?? null,
                'changed_by_user_id' => Auth::id(),
                'changed_at' => $room->status_changed_at ?? now(),
            ]);

            $room->statusChangeContext = [];
        });
    }

    public function changeStatus(RoomStatus|string $status, array $context = []): bool
    {
        $this->statusChangeContext = $context;

        return $this->update(['status' => $status instanceof RoomStatus ? $status->value : $status]);
    }

    public function roomType()
    {
        return $this->belongsTo(RoomType::class);
    }

    /**
     * Tên, giá và sức chứa của phòng lấy từ loại phòng (các cột cũ rooms.room_name/price/capacity không còn dùng).
     */
    protected function roomName(): Attribute
    {
        return Attribute::get(fn () => $this->roomType?->name ?? '—');
    }

    protected function price(): Attribute
    {
        return Attribute::get(fn () => (float) ($this->roomType?->price ?? 0));
    }

    protected function capacity(): Attribute
    {
        return Attribute::get(fn () => (int) ($this->roomType?->capacity ?? 0));
    }

    public function label(): string
    {
        return $this->room_code.' · '.$this->room_name.' · Tầng '.$this->floor;
    }

    public function bookings()
    {
        return $this->hasMany(Booking::class);
    }

    public function reviews()
    {
        return $this->hasMany(Review::class);
    }

    public function statusLogs()
    {
        return $this->hasMany(RoomStatusLog::class)->latest('changed_at')->latest('id');
    }

    public function statusChangedBy()
    {
        return $this->belongsTo(User::class, 'status_changed_by');
    }

    public function scopeBookable(Builder $query): Builder
    {
        return $query->where('status', '!=', RoomStatus::Maintenance->value);
    }

    public function scopeAvailableBetween(Builder $query, string $checkIn, string $checkOut): Builder
    {
        return $query->bookable()
            ->when(Carbon::parse($checkIn)->isToday(), fn (Builder $query) => $query->where('status', '!=', RoomStatus::Cleaning->value)
                ->whereDoesntHave('bookings', fn (Builder $bookings) => $bookings->overdueStay()))
            ->whereDoesntHave(
                'bookings',
                fn (Builder $bookings) => $bookings->overlapping($checkIn, $checkOut)
            );
    }

    public function isBookable(): bool
    {
        return $this->status !== RoomStatus::Maintenance->value;
    }

    public function unavailableReason(string $checkIn, string $checkOut): ?string
    {
        if (! $this->isBookable()) {
            return 'Phòng đang bảo trì, tạm thời không nhận đặt phòng. Vui lòng chọn phòng khác.';
        }

        if ($this->status === RoomStatus::Cleaning->value && Carbon::parse($checkIn)->isToday()) {
            return 'Phòng đang được dọn, chưa nhận khách vào ở trong hôm nay. Vui lòng chọn phòng khác.';
        }

        if (Carbon::parse($checkIn)->isToday() && $this->bookings()->overdueStay()->exists()) {
            return 'Phòng vẫn còn khách ở quá hạn trả phòng, chưa nhận khách mới trong hôm nay. Vui lòng chọn phòng khác.';
        }

        if ($this->bookings()->overlapping($checkIn, $checkOut)->exists()) {
            return 'Phòng đã có khách khác đặt trong khoảng thời gian này. Vui lòng chọn ngày khác hoặc phòng khác.';
        }

        return null;
    }

    public function statusLabel(): string
    {
        return RoomStatus::tryFrom((string) $this->status)?->label() ?? 'Không xác định';
    }

    public function statusTextClass(): string
    {
        return $this->status === RoomStatus::Available->value ? 'text-ok' : 'text-wait';
    }

    public function currentStay(): ?Booking
    {
        return $this->bookings()->where('status', BookingStatus::CheckedIn->value)->latest('check_in_date')->first();
    }

    /** Đơn gần nhất trả phòng này vào hoặc trước ngày $date (khách trước). */
    public function previousBookingBefore(string $date, ?int $ignoreBookingId = null): ?Booking
    {
        return $this->bookings()
            ->where('status', '!=', BookingStatus::Cancelled->value)
            ->whereDate('check_out_date', '<=', $date)
            ->when($ignoreBookingId, fn ($query) => $query->whereKeyNot($ignoreBookingId))
            ->orderByDesc('check_out_date')
            ->first();
    }

    /** Đơn sớm nhất nhận phòng này vào hoặc sau ngày $date (khách sau). */
    public function nextBookingAfter(string $date, ?int $ignoreBookingId = null): ?Booking
    {
        return $this->bookings()
            ->where('status', '!=', BookingStatus::Cancelled->value)
            ->whereDate('check_in_date', '>=', $date)
            ->when($ignoreBookingId, fn ($query) => $query->whereKeyNot($ignoreBookingId))
            ->orderBy('check_in_date')
            ->first();
    }

    public function upcomingBookings(): Collection
    {
        return $this->bookings()
            ->whereIn('status', [BookingStatus::AwaitingDeposit->value, BookingStatus::Confirmed->value])
            ->whereDate('check_out_date', '>', today())
            ->orderBy('check_in_date')
            ->get();
    }

    public function statusChangeProblem(string $new): ?string
    {
        $target = RoomStatus::tryFrom($new);

        if (! $target) {
            return 'Trạng thái mới không hợp lệ. Vui lòng chọn lại: Còn trống, Có khách, Đang dọn hoặc Bảo trì.';
        }

        if ($target->value === $this->status) {
            return 'Phòng đang ở trạng thái "'.$target->label().'". Vui lòng chọn trạng thái khác.';
        }

        if ($stay = $this->currentStay()) {
            return 'Phòng đang có khách lưu trú (đặt phòng '.$stay->booking_code.', trả phòng '.$stay->check_out_date->format('d/m/Y')
                .'). Không thể chuyển sang "'.$target->label().'"; trạng thái sẽ tự đổi khi khách trả phòng (check-out).';
        }

        if ($target === RoomStatus::Occupied) {
            return 'Phòng chỉ chuyển sang "Có khách" khi làm thủ tục nhận phòng (check-in) cho một đặt phòng.';
        }

        if ($target === RoomStatus::Maintenance && ($affected = $this->upcomingBookings())->isNotEmpty()) {
            $list = $affected->take(3)->map(fn (Booking $booking) => $booking->booking_code.' ('
                .$booking->check_in_date->format('d/m').' - '.$booking->check_out_date->format('d/m').')')->implode(', ');

            return 'Không thể chuyển sang "Bảo trì" vì phòng còn '.$affected->count().' đặt phòng hợp lệ: '.$list
                .($affected->count() > 3 ? '...' : '').'. Vui lòng xử lý (đổi phòng hoặc hủy) các đặt phòng này trước.';
        }

        return null;
    }
}

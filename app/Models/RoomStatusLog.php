<?php

namespace App\Models;

use App\Enums\RoomStatus;
use Illuminate\Database\Eloquent\Model;

class RoomStatusLog extends Model
{
    public const SOURCE_MANUAL = 'manual';

    public const SOURCE_CHECK_IN = 'check_in';

    public const SOURCE_CHECK_OUT = 'check_out';

    public const SOURCE_ROOM_EDIT = 'room_edit';

    public const SOURCE_TRANSFER = 'transfer';

    protected $fillable = [
        'room_id',
        'from_status',
        'to_status',
        'source',
        'booking_id',
        'note',
        'changed_by_user_id',
        'changed_at',
    ];

    protected $casts = [
        'changed_at' => 'datetime',
    ];

    public function room()
    {
        return $this->belongsTo(Room::class)->withTrashed();
    }

    public function booking()
    {
        return $this->belongsTo(Booking::class);
    }

    public function changedBy()
    {
        return $this->belongsTo(User::class, 'changed_by_user_id');
    }

    public function sourceLabel(): string
    {
        return match ($this->source) {
            self::SOURCE_CHECK_IN => 'Khách nhận phòng',
            self::SOURCE_CHECK_OUT => 'Khách trả phòng',
            self::SOURCE_ROOM_EDIT => 'Sửa thông tin phòng',
            self::SOURCE_TRANSFER => 'Đổi phòng',
            default => 'Cập nhật thủ công',
        };
    }

    public static function statusLabel(?string $status): string
    {
        return $status ? (RoomStatus::tryFrom($status)?->label() ?? $status) : '—';
    }
}

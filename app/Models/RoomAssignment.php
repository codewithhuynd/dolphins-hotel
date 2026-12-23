<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RoomAssignment extends Model
{
    public const ACTION_ASSIGN = 'assign';

    public const ACTION_REASSIGN = 'reassign';

    public const ACTION_TRANSFER = 'transfer';

    public const CAUSE_HOTEL_FAULT = 'hotel_fault';

    public const CAUSE_GUEST_REQUEST = 'guest_request';

    protected $fillable = [
        'booking_id',
        'from_room_id',
        'room_id',
        'action',
        'cause',
        'reason',
        'price_difference',
        'note',
        'assigned_by_user_id',
        'assigned_at',
    ];

    protected $casts = [
        'assigned_at' => 'datetime',
        'price_difference' => 'float',
    ];

    protected $attributes = [
        'action' => self::ACTION_ASSIGN,
        'price_difference' => 0,
    ];

    public static function causeOptions(): array
    {
        return [
            self::CAUSE_HOTEL_FAULT => 'Lỗi khách sạn',
            self::CAUSE_GUEST_REQUEST => 'Khách yêu cầu',
        ];
    }

    public function actionLabel(): string
    {
        return match ($this->action) {
            self::ACTION_REASSIGN => 'Xếp lại phòng',
            self::ACTION_TRANSFER => 'Đổi phòng',
            default => 'Xếp phòng',
        };
    }

    public function causeLabel(): ?string
    {
        return self::causeOptions()[$this->cause] ?? null;
    }

    public function booking()
    {
        return $this->belongsTo(Booking::class);
    }

    public function room()
    {
        return $this->belongsTo(Room::class)->withTrashed();
    }

    public function fromRoom()
    {
        return $this->belongsTo(Room::class, 'from_room_id')->withTrashed();
    }

    public function assignedBy()
    {
        return $this->belongsTo(User::class, 'assigned_by_user_id');
    }
}

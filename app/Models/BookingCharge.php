<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BookingCharge extends Model
{
    protected $fillable = [
        'booking_id',
        'description',
        'quantity',
        'unit_price',
        'amount',
        'note',
        'created_by_user_id',
    ];

    protected $casts = [
        'quantity' => 'integer',
        'unit_price' => 'decimal:2',
        'amount' => 'decimal:2',
    ];

    public const SUGGESTIONS = [
        'Minibar',
        'Giặt ủi',
        'Ăn sáng thêm',
        'Đồ uống tại quầy bar',
        'Đưa đón sân bay',
        'Phụ thu trả phòng muộn',
        'Phụ thu thêm người',
        'Bồi thường hư hỏng đồ dùng',
    ];

    public function booking()
    {
        return $this->belongsTo(Booking::class);
    }

    public function createdBy()
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }
}

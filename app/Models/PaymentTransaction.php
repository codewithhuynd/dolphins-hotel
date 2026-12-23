<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class PaymentTransaction extends Model
{
    public const METHOD_CASH = 'cash';

    public const METHOD_BANKING = 'banking';

    /** Thanh toán cọc online qua cổng VNPay (reference_code = vnp_TransactionNo). */
    public const METHOD_VNPAY = 'vnpay';

    public const STATUS_SUCCESS = 'success';

    public const STATUS_REFUNDED = 'refunded';

    protected $fillable = [
        'transaction_code',
        'booking_id',
        'payment_id',
        'amount',
        'method',
        'reference_code',
        'status',
        'note',
        'gateway_response',
        'idempotency_key',
        'recorded_by_user_id',
        'recorded_at',
    ];

    protected $casts = [
        'recorded_at' => 'datetime',
        'gateway_response' => 'array',
    ];

    /** Phương thức lễ tân ghi nhận tại quầy (VNPay chỉ do cổng thanh toán ghi). */
    public static function methodOptions(): array
    {
        return [
            self::METHOD_CASH => 'Tiền mặt',
            self::METHOD_BANKING => 'Chuyển khoản',
        ];
    }

    public static function generateCode(): string
    {
        do {
            $code = 'TT-'.strtoupper(Str::random(8));
        } while (static::where('transaction_code', $code)->exists());

        return $code;
    }

    public function booking()
    {
        return $this->belongsTo(Booking::class);
    }

    public function payment()
    {
        return $this->belongsTo(Payment::class);
    }

    public function recordedBy()
    {
        return $this->belongsTo(User::class, 'recorded_by_user_id');
    }

    public function methodLabel(): string
    {
        return match ($this->method) {
            self::METHOD_VNPAY => 'VNPay',
            default => self::methodOptions()[$this->method] ?? 'Khác',
        };
    }

    public function statusLabel(): string
    {
        return $this->status === self::STATUS_REFUNDED ? 'Đã hoàn tiền' : 'Thành công';
    }

    public function refunds()
    {
        return $this->hasMany(RefundTransaction::class);
    }

    public function refundableAmount(): float
    {
        return max(round((float) $this->amount - (float) $this->refunds()->sum('amount'), 2), 0);
    }
}

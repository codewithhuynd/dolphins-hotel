<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class RefundTransaction extends Model
{
    public const STATUS_COMPLETED = 'completed';

    protected $fillable = [
        'refund_code',
        'booking_cancellation_id',
        'booking_id',
        'payment_transaction_id',
        'amount',
        'method',
        'reference_code',
        'bank_name',
        'bank_account_number',
        'bank_account_name',
        'status',
        'note',
        'idempotency_key',
        'refunded_by_user_id',
        'refunded_at',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'refunded_at' => 'datetime',
    ];

    public static function generateCode(): string
    {
        do {
            $code = 'HT-'.strtoupper(Str::random(8));
        } while (self::where('refund_code', $code)->exists());

        return $code;
    }

    public function cancellation()
    {
        return $this->belongsTo(BookingCancellation::class, 'booking_cancellation_id');
    }

    public function booking()
    {
        return $this->belongsTo(Booking::class);
    }

    public function paymentTransaction()
    {
        return $this->belongsTo(PaymentTransaction::class);
    }

    public function refundedBy()
    {
        return $this->belongsTo(User::class, 'refunded_by_user_id');
    }

    public function methodLabel(): string
    {
        return PaymentTransaction::methodOptions()[$this->method] ?? $this->method;
    }

    public function statusLabel(): string
    {
        return $this->status === self::STATUS_COMPLETED ? 'Đã hoàn tiền' : $this->status;
    }
}

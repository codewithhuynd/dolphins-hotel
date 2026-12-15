<?php

namespace App\Models;

use App\Enums\PaymentStatus;
use App\Enums\PaymentType;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Payment extends Model
{
    use HasFactory;

    protected $fillable = [
        'booking_id',
        'type',
        'transaction_code',
        'deposit_amount',
        'payment_method',
        'status',
        'paid_at',
        'proof_image',
        'deposit_deadline',
    ];

    protected $casts = [
        'paid_at' => 'datetime',
        'deposit_deadline' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::saved(function (Payment $payment) {
            $justPaid = $payment->status === PaymentStatus::Paid->value
                && ($payment->wasRecentlyCreated || $payment->wasChanged('status'));

            if (! $justPaid || $payment->transactions()->exists() || ! $payment->booking) {
                return;
            }

            $amount = min($payment->amount, $payment->booking->remainingToPay());

            if ($amount <= 0) {
                return;
            }

            $payment->transactions()->create([
                'transaction_code' => PaymentTransaction::generateCode(),
                'booking_id' => $payment->booking_id,
                'amount' => $amount,
                'method' => $payment->payment_method === 'cash' ? PaymentTransaction::METHOD_CASH : PaymentTransaction::METHOD_BANKING,
                'status' => PaymentTransaction::STATUS_SUCCESS,
                'note' => 'Xác nhận '.mb_strtolower($payment->displayTypeLabel()).' '.$payment->transaction_code.'.',
                'recorded_by_user_id' => auth()->id(),
                'recorded_at' => $payment->paid_at ?? now(),
            ]);
        });
    }

    public function booking()
    {
        return $this->belongsTo(Booking::class);
    }

    public function transactions()
    {
        return $this->hasMany(PaymentTransaction::class);
    }

    protected function amount(): Attribute
    {
        return Attribute::get(fn () => (float) $this->deposit_amount);
    }

    public function scopeDeposit($query)
    {
        return $query->where('type', PaymentType::Deposit->value);
    }

    public function scopeFinal($query)
    {
        return $query->where('type', PaymentType::Final->value);
    }

    public function isDeposit(): bool
    {
        return $this->type === PaymentType::Deposit->value;
    }

    public function isFinal(): bool
    {
        return $this->type === PaymentType::Final->value;
    }

    public function isPaid(): bool
    {
        return $this->status === PaymentStatus::Paid->value;
    }

    public function canReceiveProof(): bool
    {
        return in_array($this->status, PaymentStatus::awaitingProofValues(), true);
    }

    public function displayTypeLabel(): string
    {
        return PaymentType::tryFrom((string) $this->type)?->label() ?? 'Không xác định';
    }

    public function displayStatusLabel(): string
    {
        return PaymentStatus::labelOf($this->status);
    }

    public function displayMethodLabel(): string
    {
        return match ($this->payment_method) {
            'cash' => 'Tiền mặt',
            'banking' => 'Chuyển khoản ngân hàng',
            'momo' => 'Ví MoMo',
            'vnpay' => 'VNPay',
            default => 'Không xác định',
        };
    }
}

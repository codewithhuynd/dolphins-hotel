<?php

namespace App\Models;

use App\Enums\BookingStatus;
use App\Enums\PaymentStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Khoản cọc của một đơn đặt phòng (mỗi đơn đúng một khoản).
 * Tiền thực nhận (VNPay hoặc tại quầy) nằm ở payment_transactions.
 *
 * @property \Illuminate\Support\Carbon|null $deposit_deadline
 * @property \Illuminate\Support\Carbon|null $paid_at
 */
class Payment extends Model
{
    use HasFactory;

    protected $fillable = [
        'booking_id',
        'transaction_code',
        'gateway_txn_ref',
        'amount',
        'status',
        'paid_at',
        'deposit_deadline',
    ];

    protected $casts = [
        'amount' => 'float',
        'paid_at' => 'datetime',
        'deposit_deadline' => 'datetime',
    ];

    protected static function booted(): void
    {
        // Dữ liệu tạo trực tiếp ở trạng thái "đã thanh toán" (seed, test) vẫn phải có giao dịch tiền tương ứng.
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
                'method' => $payment->booking->isWalkIn() ? PaymentTransaction::METHOD_CASH : PaymentTransaction::METHOD_VNPAY,
                'status' => PaymentTransaction::STATUS_SUCCESS,
                'note' => 'Thanh toán tiền cọc '.$payment->transaction_code.'.',
                'recorded_by_user_id' => auth()->id(),
                'recorded_at' => $payment->paid_at ?? now(),
            ]);
        });
    }

    public static function generateCode(): string
    {
        do {
            $code = 'DEP-'.strtoupper(Str::random(10));
        } while (static::where('transaction_code', $code)->exists());

        return $code;
    }

    public function booking()
    {
        return $this->belongsTo(Booking::class);
    }

    public function transactions()
    {
        return $this->hasMany(PaymentTransaction::class);
    }

    public function isPaid(): bool
    {
        return $this->status === PaymentStatus::Paid->value;
    }

    public function isUnpaid(): bool
    {
        return $this->status === PaymentStatus::Unpaid->value;
    }

    /** Còn trong thời gian giữ phòng để khách thanh toán (hoặc thanh toán lại). */
    public function isHoldValid(): bool
    {
        return $this->isUnpaid()
            && $this->deposit_deadline?->isFuture()
            && $this->booking?->hasStatus(BookingStatus::AwaitingDeposit);
    }

    public function secondsLeft(): int
    {
        return $this->deposit_deadline ? max((int) now()->diffInSeconds($this->deposit_deadline, false), 0) : 0;
    }

    public function vnpayTransaction(): ?PaymentTransaction
    {
        return $this->transactions()->where('method', PaymentTransaction::METHOD_VNPAY)->latest('recorded_at')->first();
    }

    public function displayStatusLabel(): string
    {
        return PaymentStatus::labelOf($this->status);
    }
}

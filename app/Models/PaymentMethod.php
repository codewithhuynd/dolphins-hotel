<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PaymentMethod extends Model
{
    public const TYPES = [
        'bank_transfer' => 'Chuyển khoản ngân hàng',
        'momo' => 'MoMo',
        'vnpay' => 'VNPay',
        'cash' => 'Tiền mặt',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    /**
     * Giá trị ghi vào cột payments.payment_method (enum: cash, banking, momo, vnpay).
     * Loại "bank_transfer" của phương thức thanh toán tương ứng với "banking".
     */
    public function paymentColumnValue(): string
    {
        return match ($this->type) {
            'cash' => 'cash',
            'momo' => 'momo',
            'vnpay' => 'vnpay',
            default => 'banking',
        };
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->type] ?? $this->type;
    }

    protected $fillable = [
        'name',
        'type',
        'bank_name',
        'account_name',
        'account_number',
        'phone_number',
        'qr_image',
        'description',
        'is_active',
    ];
}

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

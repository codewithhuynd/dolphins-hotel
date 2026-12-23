<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PaymentMethod extends Model
{
    /** Phương thức thu tiền tại quầy. Cọc online chỉ qua cổng VNPay (config/vnpay.php), không cấu hình ở đây. */
    public const TYPES = [
        'bank_transfer' => 'Chuyển khoản ngân hàng',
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

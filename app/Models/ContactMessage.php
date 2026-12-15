<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ContactMessage extends Model
{
    protected $fillable = [
        'user_id',
        'name',
        'email',
        'message',
        'status',
        'reply_message',
        'replied_at',
    ];

    public function statusLabel(): string
    {
        return match ($this->status) {
            'read' => 'Đã đọc',
            'replied' => 'Đã trả lời',
            default => 'Chưa đọc',
        };
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}

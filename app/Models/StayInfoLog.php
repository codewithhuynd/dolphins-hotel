<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StayInfoLog extends Model
{
    protected $fillable = ['booking_id', 'summary', 'changed_by_user_id', 'changed_at'];

    protected $casts = ['changed_at' => 'datetime'];

    public function changedBy()
    {
        return $this->belongsTo(User::class, 'changed_by_user_id');
    }
}

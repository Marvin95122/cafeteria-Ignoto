<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class VipPointMovement extends Model
{
    use UsesUtcTimestamps;

    protected $fillable = [
        'customer_id', 'order_id', 'user_id', 'order_state_change_id',
        'type', 'points', 'balance_before', 'balance_after', 'reason',
    ];

    protected $casts = [
        'points' => 'integer',
        'balance_before' => 'integer',
        'balance_after' => 'integer',
        'legacy' => 'boolean',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}

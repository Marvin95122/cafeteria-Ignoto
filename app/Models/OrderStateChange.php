<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class OrderStateChange extends Model
{
    use UsesUtcTimestamps;

    protected $fillable = [
        'order_id', 'cash_register_id', 'user_id', 'version', 'operation',
        'inventory_action', 'reason', 'manual_movements', 'refunds_separated',
    ];

    protected $casts = ['manual_movements' => 'array', 'version' => 'integer', 'refunds_separated' => 'boolean'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function pointMovements(): HasMany
    {
        return $this->hasMany(VipPointMovement::class);
    }
}

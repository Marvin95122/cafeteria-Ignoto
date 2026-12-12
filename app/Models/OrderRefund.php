<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class OrderRefund extends Model
{
    use UsesUtcTimestamps;

    public const UPDATED_AT = null;

    protected $fillable = ['order_state_change_id', 'requested_by', 'request_key', 'requested_cents', 'method', 'reason', 'source'];

    protected $casts = ['requested_cents' => 'integer'];

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function cancellation(): BelongsTo
    {
        return $this->belongsTo(OrderStateChange::class, 'order_state_change_id');
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function resolution(): HasOne
    {
        return $this->hasOne(OrderRefundResolution::class);
    }

    public function scopePending(Builder $query): Builder
    {
        return $query->whereDoesntHave('resolution');
    }

    public function getStatusAttribute(): string
    {
        return $this->resolution?->kind ?? 'pendiente';
    }
}

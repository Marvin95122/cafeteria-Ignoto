<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrderRefundResolution extends Model
{
    use UsesUtcTimestamps;

    public const UPDATED_AT = null;

    protected $primaryKey = 'order_refund_id';

    public $incrementing = false;

    protected $fillable = ['user_id', 'kind', 'confirmed_cents', 'reference', 'cash_register_id', 'expense_id', 'reason'];

    protected $casts = ['confirmed_cents' => 'integer'];

    public function refund(): BelongsTo
    {
        return $this->belongsTo(OrderRefund::class, 'order_refund_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function cashRegister(): BelongsTo
    {
        return $this->belongsTo(CashRegister::class);
    }
}

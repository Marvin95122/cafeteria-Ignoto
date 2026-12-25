<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CashRegister extends Model
{
    use UsesUtcTimestamps;

    protected $fillable = [
        'user_id',
        'closed_by',
        'opening_amount',
        'expected_amount',
        'actual_amount',
        'difference_amount',
        'notes',
        'status',
        'opened_at',
        'closed_at',
        'closing_snapshot',
    ];

    protected $casts = [
        'opened_at' => 'datetime',
        'closed_at' => 'datetime',
        'closing_snapshot' => 'array',
    ];

    public static function onlyOpen(bool $lock = false): ?self
    {
        $registers = self::where('status', 'abierta')
            ->when($lock, fn ($query) => $query->lockForUpdate())
            ->orderBy('id')->limit(2)->get();

        return $registers->count() === 1 ? $registers->first() : null;
    }

    public function orders()
    {
        return $this->hasMany(Order::class);
    }

    // Usuario que abrió la caja
    public function user()
    {
        return $this->belongsTo(User::class);
    }

    // Usuario que cerró la caja
    public function closedBy()
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    // Gastos registrados en este turno/corte
    public function expenses()
    {
        return $this->hasMany(Expense::class);
    }

    public function movements()
    {
        return $this->hasMany(CashMovement::class);
    }

    public function adjustments()
    {
        return $this->hasMany(CashRegisterAdjustment::class);
    }

    public function refundResolutions()
    {
        return $this->hasMany(OrderRefundResolution::class);
    }
}

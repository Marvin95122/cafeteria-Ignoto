<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Customer extends Model
{
    use UsesUtcTimestamps;

    use HasFactory;

    public const MAX_POINTS = 2_147_483_647;

    protected $hidden = ['points_ledger_head'];

    protected $fillable = [
        'name',
        'phone',
        'active',
        'earn_points',
    ];

    protected $casts = [
        'earn_points' => 'boolean',
        'points' => 'integer',
        'points_opening_balance' => 'integer',
        'points_opening_at' => 'datetime',
        'points_version' => 'integer',
    ];

    public function pointMovements()
    {
        return $this->hasMany(VipPointMovement::class);
    }

    // Relación: Un cliente puede tener muchas órdenes (recibos)
    public function orders()
    {
        return $this->hasMany(Order::class);
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class InventoryMovement extends Model
{
    use UsesUtcTimestamps;

    private const OPERATIONS = ['devolucion' => 'cancelacion', 'reactivacion' => 'reactivacion'];

    protected $fillable = [
        'ingredient_id',
        'order_state_change_id',
        'user_id',
        'type',
        'quantity',
        'reason'
    ];

    // Relacion: El movimiento pertenece a un Ingrediente especifico
    public function ingredient()
    {
        return $this->belongsTo(Ingredient::class);
    }

    // Relacion: El movimiento fue registrado por un Usuario especifico
    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function orderStateChange()
    {
        return $this->belongsTo(OrderStateChange::class);
    }

    public function scopeForLedger(Builder $query): Builder
    {
        $stockMovements = static::query()->select(
            'id', 'ingredient_id', 'order_state_change_id', 'user_id', 'type', 'quantity', 'reason', 'created_at'
        );

        // La cancelación por merma acredita el consumo de la venta en la bitácora.
        $ticketLosses = OrderStateChange::query()
            ->where('operation', 'cancelacion')->where('inventory_action', 'merma')
            ->selectRaw("-id AS id, NULL AS ingredient_id, id AS order_state_change_id, user_id, 'merma' AS type, NULL AS quantity, reason, created_at");

        return $query->fromSub($stockMovements->unionAll($ticketLosses)->toBase(), $this->getTable());
    }

    public function getDisplayTypeAttribute(): string
    {
        $event = $this->orderStateChange;
        if ($this->type === 'venta' && $event?->inventory_action === 'devolver') {
            return array_search($event->operation, self::OPERATIONS, true) ?: $this->type;
        }

        return $this->type;
    }

    public function scopeForDisplayType(Builder $query, string $type): Builder
    {
        if ($type === 'venta') {
            return $query->where('type', 'venta')->whereDoesntHave('orderStateChange', fn ($events) => $events
                ->where('inventory_action', 'devolver')->whereIn('operation', array_values(self::OPERATIONS)));
        }

        return $query->where(function ($movements) use ($type) {
            $movements->where('type', $type);
            if (isset(self::OPERATIONS[$type])) {
                $movements->orWhere(fn ($legacy) => $legacy->where('type', 'venta')
                    ->whereHas('orderStateChange', fn ($events) => $events->where('inventory_action', 'devolver')
                        ->where('operation', self::OPERATIONS[$type])));
            }
        });
    }
}

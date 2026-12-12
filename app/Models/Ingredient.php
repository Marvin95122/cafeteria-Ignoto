<?php

namespace App\Models;

use App\Support\Decimal;
use Brick\Math\BigDecimal;
use Brick\Math\Exception\NumberFormatException;
use Brick\Math\RoundingMode;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Ingredient extends Model
{
    use UsesUtcTimestamps;

    use HasFactory;

    protected $fillable = ['name', 'unit', 'current_quantity', 'active'];

    // Relación con productos
    public function products()
    {
        return $this->belongsToMany(Product::class)
                    ->withPivot('quantity')
                    ->withTimestamps();
    }

    public function extras()
    {
        return $this->belongsToMany(Extra::class, 'extra_ingredient')
            ->withPivot('quantity')
            ->withTimestamps();
    }

    public function inventoryMovements()
    {
        return $this->hasMany(InventoryMovement::class);
    }

    public function inventoryBalance(bool $requireActive = true): ?BigDecimal
    {
        if (($requireActive && ! $this->active) || ! filled($this->unit)) {
            return null;
        }

        try {
            $balance = BigDecimal::of((string) $this->current_quantity);
        } catch (NumberFormatException) {
            return null;
        }

        return $balance->isNegative() || $balance->isGreaterThan(Decimal::format(Decimal::MAX_AMOUNT))
            ? null
            : $balance;
    }

    // Solo las centésimas completas se pueden comprometer en una receta.
    public function availableHundredths(): ?int
    {
        return $this->inventoryBalance()?->toScale(2, RoundingMode::DOWN)->getUnscaledValue()->toInt();
    }

    public function getFullQuantityAttribute()
    {
        $qty = $this->current_quantity;
        $unit = $this->unit;

        // Lógica para Peso (Gramos a Kilos)
        if ($unit == 'g') {
            if ($qty >= 1000) {
                return ($qty / 1000) . ' kg'; // Ej: 1200g -> 1.2 kg
            }
            return $qty . ' g';
        }

        // Lógica para Líquidos (Mililitros a Litros)
        if ($unit == 'ml') {
            if ($qty >= 1000) {
                return ($qty / 1000) . ' L'; // Ej: 1500ml -> 1.5 L
            }
            return $qty . ' ml';
        }

        // Si son piezas u otra cosa, se devuelve normal
        return $qty . ' ' . $unit;
    }
}
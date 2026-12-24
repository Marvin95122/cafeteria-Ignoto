<?php

namespace App\Models;

use App\Support\Decimal;
use Brick\Math\BigDecimal;
use Brick\Math\Exception\NumberFormatException;
use Brick\Math\RoundingMode;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Ingredient extends Model
{
    use UsesUtcTimestamps;

    use HasFactory;

    protected $fillable = ['name', 'unit', 'current_quantity', 'minimum_stock', 'active'];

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

    public static function defaultMinimumStock(string $unit): string
    {
        return match ($unit) {
            'pza' => '5',
            'kg', 'l' => '0.5',
            default => '500',
        };
    }

    public function scopeLowStock(Builder $query): Builder
    {
        return $query->where('active', true)
            ->whereColumn('current_quantity', '<=', 'minimum_stock');
    }

    public function isLowStock(): bool
    {
        return (bool) $this->active
            && BigDecimal::of((string) $this->current_quantity)
                ->isLessThanOrEqualTo((string) ($this->minimum_stock ?? self::defaultMinimumStock($this->unit)));
    }

    public function getFullQuantityAttribute(): string
    {
        return $this->formatQuantity((string) $this->current_quantity);
    }

    public function getFullMinimumStockAttribute(): string
    {
        return $this->formatQuantity((string) ($this->minimum_stock ?? self::defaultMinimumStock($this->unit)));
    }

    private function formatQuantity(string $quantity): string
    {
        $amount = BigDecimal::of($quantity);

        if (in_array($this->unit, ['g', 'ml'], true) && $amount->isGreaterThanOrEqualTo(1000)) {
            // Las cantidades de inventario tienen hasta ocho decimales. Mover
            // tres posiciones mantiene toda la precisión sin redondear.
            $converted = $amount->dividedBy(1000, 11);

            return Decimal::compact((string) $converted).' '.($this->unit === 'g' ? 'kg' : 'L');
        }

        return Decimal::compact($quantity).' '.$this->unit;
    }
}
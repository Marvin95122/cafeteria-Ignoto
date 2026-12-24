<?php

namespace App\Models;

use App\Support\Decimal;
use Illuminate\Database\Eloquent\Model;

class Product extends Model
{
    use UsesUtcTimestamps;

    protected $fillable = [
        'name',
        'category_id',
        'price',
        'stock',
        'minimum_stock',
        'image',
        'active',
        'use_dynamic_stock',
    ];
    
    public const MAX_STOCK = 2_147_483_647;

    // Relación con Categoría
    public function category()
    {
        return $this->belongsTo(Category::class);
    }

    // Relación con Extras (Muchos a Muchos)
    public function extras()
    {
        return $this->belongsToMany(Extra::class)
            ->withPivot('price', 'active')
            ->withTimestamps();
    }

    // Relación con Ingredientes (Materia Prima)
    public function ingredients()
    {
        return $this->belongsToMany(Ingredient::class)
            ->withPivot('quantity') // Guardamos cuánto usa de cada ingrediente
            ->withTimestamps();
    }

    public function getCalculatedStockAttribute(): int
    {
        if (! $this->use_dynamic_stock) {
            return max(0, (int) $this->stock);
        }

        if ($this->ingredients->isEmpty() || $this->ingredients->pluck('id')->duplicates()->isNotEmpty()) {
            return 0;
        }

        return $this->ingredients->min(function (Ingredient $ingredient): int {
            $required = Decimal::hundredths($ingredient->pivot->quantity);
            $available = $ingredient->availableHundredths();

            return $required && $available !== null
                ? min(self::MAX_STOCK, intdiv($available, $required))
                : 0;
        });
    }

    public function isLowStock(): bool
    {
        return (bool) $this->active && $this->calculated_stock <= (int) ($this->minimum_stock ?? 5);
    }

    public static function refreshRecipeStock(array $ingredientIds): void
    {
        if ($ingredientIds === []) {
            return;
        }

        $products = self::where('use_dynamic_stock', true)
            ->whereHas('ingredients', fn ($query) => $query->whereIn('ingredients.id', $ingredientIds))
            ->with('ingredients')->orderBy('id')->get();

        foreach ($products as $product) {
            $product->update(['stock' => $product->calculated_stock]);
        }
    }

    public function orderItems()
    {
        return $this->hasMany(OrderItem::class);
    }
}
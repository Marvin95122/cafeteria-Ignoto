<?php

namespace App\Models;

use App\Support\Decimal;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

class OrderInventoryManifest extends Model
{
    protected $primaryKey = 'order_id';

    public $incrementing = false;

    public $timestamps = false;

    protected $fillable = ['snapshot'];

    protected $casts = ['snapshot' => 'array'];

    public function matches(Collection $items): bool
    {
        if (($this->snapshot['version'] ?? null) !== 1 || $items->isEmpty()) {
            return false;
        }

        $observed = [];
        foreach ($items->sortBy('id') as $item) {
            $extras = $item->extras;
            if ($extras === null && $item->getRawOriginal('extras') !== null) {
                return false;
            }

            $line = self::describeLine($item->id, $item->getAttributes(), $extras, $item->consumptions);
            if ($line === null) {
                return false;
            }

            $observed[] = $line;
        }

        return ($this->snapshot['lines'] ?? null) === $observed;
    }

    /**
     * Captura la misma representación de cantidades y orígenes al cobrar
     * y al revisar las filas persistidas, sin consultar el catálogo.
     */
    public static function describeLine(int $id, array $line, mixed $extras, iterable $consumptions): ?array
    {
        $quantity = self::integer($line['quantity'], 1, Product::MAX_STOCK);
        $productId = self::integer($line['product_id'], 1);
        $manual = self::integer($line['manual_stock_units'], 0, Product::MAX_STOCK);
        if ($quantity === null || $productId === null || ! in_array($manual, [0, $quantity], true)) {
            return null;
        }

        if ($extras !== null && (! is_array($extras) || ! array_is_list($extras))) {
            return null;
        }

        $extraIds = [];
        foreach ($extras ?? [] as $extra) {
            $extraId = is_array($extra) ? self::integer($extra['id'] ?? null, 1) : null;
            if ($extraId === null || isset($extraIds[$extraId])) {
                return null;
            }

            $extraIds[$extraId] = $extraId;
        }
        sort($extraIds, SORT_NUMERIC);
        $components = [];
        $hasRecipe = false;

        foreach ($consumptions as $consumption) {
            $row = $consumption instanceof OrderItemConsumption ? $consumption->getAttributes() : $consumption;
            $ingredientId = self::integer($row['ingredient_id'], 1);
            $extraId = $row['extra_id'] === null ? null : self::integer($row['extra_id'], 1);
            $amount = Decimal::hundredths($row['quantity']);
            $unit = $row['unit'];
            $name = $row['ingredient_name'];
            $key = ($extraId ?? 0).':'.$ingredientId;

            if ($ingredientId === null || ! $amount || $amount % $quantity !== 0
                || ! is_string($unit) || trim($unit) === '' || ! is_string($name) || trim($name) === ''
                || isset($components[$key])
                || ($row['extra_id'] !== null && ($extraId === null || ! in_array($extraId, $extraIds, true)))) {
                return null;
            }

            $hasRecipe = $hasRecipe || $extraId === null;
            $components[$key] = [
                'extra_id' => $extraId,
                'ingredient_id' => $ingredientId,
                'ingredient_name' => $name,
                'unit' => $unit,
                'amount_hundredths' => $amount,
                'per_unit_hundredths' => intdiv($amount, $quantity),
            ];
        }

        if ($hasRecipe !== ($manual === 0)) {
            return null;
        }

        ksort($components, SORT_STRING);

        return [
            'line_id' => $id,
            'product_id' => $productId,
            'quantity' => $quantity,
            'manual_stock_units' => $manual,
            'extra_ids' => $extraIds,
            'components' => array_values($components),
        ];
    }

    private static function integer(mixed $value, int $minimum, int $maximum = PHP_INT_MAX): ?int
    {
        if (! is_int($value) && ! is_string($value)) {
            return null;
        }

        $parsed = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => $minimum, 'max_range' => $maximum]]);

        return $parsed === false ? null : $parsed;
    }
}

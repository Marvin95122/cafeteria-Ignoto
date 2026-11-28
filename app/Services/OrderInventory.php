<?php

namespace App\Services;

use App\Models\Ingredient;
use App\Models\InventoryMovement;
use App\Models\Order;
use App\Models\OrderStateChange;
use App\Models\Product;
use App\Support\Decimal;
use Illuminate\Validation\ValidationException;

final class OrderInventory
{
    public static function apply(Order $order, OrderStateChange $event, bool $restore): void
    {
        $order->load(['inventoryManifest', 'items.consumptions']);
        if (! $order->hasInventoryHistory()) {
            self::reject('El consumo histórico del ticket está incompleto o no se puede verificar. Solicita una revisión administrativa.');
        }

        $manual = [];
        $ingredients = [];
        foreach ($order->items as $item) {
            if ($item->manual_stock_units > 0) {
                $manual[$item->product_id] = ($manual[$item->product_id] ?? 0) + $item->manual_stock_units;
            }

            foreach ($item->consumptions as $consumption) {
                $id = $consumption->ingredient_id;
                $previous = $ingredients[$id] ?? ['amount' => 0, 'unit' => $consumption->unit];
                $amount = Decimal::hundredths($consumption->getRawOriginal('quantity'));
                if (! $amount || $previous['unit'] !== $consumption->unit) {
                    self::reject('El historial contiene cantidades o unidades incompatibles. Solicita una revisión administrativa.');
                }

                $ingredients[$id] = ['amount' => $previous['amount'] + $amount, 'unit' => $consumption->unit];
            }
        }

        $manualMovements = self::updateProducts($manual, $restore);
        self::updateIngredients($ingredients, $order, $event, $restore);
        $event->update(['manual_movements' => $manualMovements]);
        Product::refreshRecipeStock(array_keys($ingredients));
    }

    private static function updateProducts(array $amounts, bool $restore): array
    {
        $products = Product::whereKey(array_keys($amounts))->orderBy('id')->lockForUpdate()->get();
        if ($products->count() !== count($amounts)) {
            self::reject('Falta un producto manual del ticket. Solicita una revisión administrativa.');
        }

        $movements = [];
        foreach ($products as $product) {
            if ($product->use_dynamic_stock) {
                self::reject("{$product->name} cambió a inventario por receta. Revisa su modalidad antes de modificar el ticket.");
            }

            $before = filter_var($product->stock, FILTER_VALIDATE_INT);
            $delta = $restore ? -$amounts[$product->id] : $amounts[$product->id];
            $after = $before + $delta;
            if ($before === false || $before < 0 || $after < 0 || $after > Product::MAX_STOCK
                || ! Product::whereKey($product->id)->where('use_dynamic_stock', false)
                    ->where('stock', $before)->update(['stock' => $after])) {
                self::reject("Las existencias de {$product->name} no permiten completar la operación.");
            }

            $movements[] = ['product_id' => $product->id, 'delta' => $delta, 'before' => $before, 'after' => $after];
        }

        return $movements;
    }

    private static function updateIngredients(array $amounts, Order $order, OrderStateChange $event, bool $restore): void
    {
        $ingredients = Ingredient::whereKey(array_keys($amounts))->orderBy('id')->lockForUpdate()->get();
        if ($ingredients->count() !== count($amounts)) {
            self::reject('Falta un ingrediente del ticket. Solicita una revisión administrativa.');
        }

        foreach ($ingredients as $ingredient) {
            $required = $amounts[$ingredient->id];
            if ($required['unit'] !== $ingredient->unit) {
                self::reject("Cambió la unidad de {$ingredient->name}. Revisa la unidad histórica antes de modificar el ticket.");
            }

            $balance = $ingredient->inventoryBalance(requireActive: false);
            if ($balance === null || $required['amount'] > Decimal::MAX_AMOUNT) {
                self::reject("El saldo de {$ingredient->name} requiere una revisión administrativa.");
            }

            $amount = Decimal::format($required['amount']);
            $after = $restore ? $balance->minus($amount) : $balance->plus($amount);
            if ($after->isNegative() || $after->isGreaterThan(Decimal::format(Decimal::MAX_AMOUNT))
                || ! Ingredient::whereKey($ingredient->id)
                    ->where('current_quantity', $ingredient->current_quantity)
                    ->update(['current_quantity' => (string) $after])) {
                self::reject("Las existencias de {$ingredient->name} no permiten completar la operación.");
            }

            InventoryMovement::create([
                'ingredient_id' => $ingredient->id,
                'order_state_change_id' => $event->id,
                'user_id' => $event->user_id,
                'type' => $restore ? 'reactivacion' : 'devolucion',
                'quantity' => $amount,
                'reason' => ($restore ? 'Reactivación' : 'Devolución')." del ticket #{$order->id}",
            ]);
        }
    }

    private static function reject(string $message): never
    {
        throw ValidationException::withMessages(['inventario' => $message]);
    }
}

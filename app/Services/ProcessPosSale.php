<?php

namespace App\Services;

use App\Models\CashRegister;
use App\Models\Customer;
use App\Models\Ingredient;
use App\Models\InventoryMovement;
use App\Models\Order;
use App\Models\OrderInventoryManifest;
use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use App\Support\Decimal;
use App\Support\InventoryTransaction;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

final class ProcessPosSale
{
    public function execute(array $data, int $userId): Order
    {
        return InventoryTransaction::run(function () use ($data, $userId) {
            $register = CashRegister::onlyOpen(lock: true);
            if (! $register) {
                $this->reject('payment_method', 'Abre la caja antes de cobrar una venta.');
            }
            if (isset($data['cash_register_id']) && (int) $data['cash_register_id'] !== $register->id) {
                $this->reject('payment_method', 'El turno de caja cambió. Actualiza el POS antes de cobrar.');
            }

            $percent = $data['discount_percent'] ?? 0;
            $fixed = Decimal::hundredths($data['discount_fixed'] ?? 0);
            if ($fixed === null || isset($data['discount_percent'], $data['discount_fixed'])) {
                $this->reject('discount_fixed', 'Indica un único descuento válido.');
            }
            $hasDiscount = $percent > 0 || $fixed > 0;
            if ($hasDiscount && ! User::lockForUpdate()->find($userId)?->canDiscountOrders()) {
                throw new AuthorizationException('Solo un administrador o gerente activo puede aplicar descuentos.');
            }

            $checkoutKey = $data['checkout_key'] ?? null;
            if ($checkoutKey && Order::where('checkout_key', $checkoutKey)->exists()) {
                throw new ConflictHttpException('Este cobro ya se registró. Consulta el historial antes de continuar.');
            }

            [$lines, $products, $manual, $ingredients, $subtotal] = $this->buildCart($data['items']);
            if ($fixed > $subtotal) {
                $this->reject('discount_fixed', 'El descuento supera el subtotal vigente de la orden.');
            }
            $discount = $fixed ?: $this->discountCents($subtotal, $percent);
            $total = $subtotal - $discount;
            $method = $data['payment_method'];
            $received = null;
            if ($method === 'efectivo') {
                $received = Decimal::hundredths($data['cash_received'] ?? 0);
                if ($received === null || $received < $total) {
                    $this->reject('cash_received', 'El efectivo recibido no cubre el total vigente de $'.Decimal::format($total).'.');
                }
                if ($total === 0 && $received !== 0) {
                    $this->reject('cash_received', 'El total es cero. Registra la venta sin recibir efectivo.');
                }
            }

            $customerId = $data['customer_id'] ?? null;
            $customer = $customerId === null ? null : Customer::lockForUpdate()->find($customerId);
            if ($customerId !== null && (! $customer || ! $customer->active)) {
                $this->reject('customer_id', 'El cliente VIP elegido ya no está activo o no existe.');
            }

            [$earned, $used] = $this->salePoints($customer, $method, $total);
            $this->reserveStock($products, $manual, $ingredients);

            $order = Order::create([
                'user_id' => $userId,
                'cash_register_id' => $register->id,
                'customer_id' => $customerId,
                'checkout_key' => $checkoutKey,
                'discount_percent' => $percent,
                'discount_amount' => Decimal::format($discount),
                'discount_authorized_by' => $hasDiscount ? $userId : null,
                'total' => Decimal::format($total),
                'payment_method' => $method,
                'cash_received' => $received === null ? null : Decimal::format($received),
                'cash_change' => $received === null ? null : Decimal::format($received - $total),
                'points_earned' => $earned,
                'points_used' => $used,
                'status' => 'completado',
            ]);

            $manifest = [];
            $runningSubtotal = $allocated = 0;
            foreach ($lines as $line) {
                // Solo para informes por producto. Las diferencias entre acumulados
                // reparten hasta el último centavo sin cambiar precios ni subtotales.
                $runningSubtotal += Decimal::hundredths($line['subtotal']);
                $runningDiscount = $fixed > 0
                    ? BigDecimal::of($runningSubtotal)->multipliedBy($fixed)->dividedBy($subtotal, 0, RoundingMode::HALF_UP)->toInt()
                    : $this->discountCents($runningSubtotal, $percent);
                $line['discount_share'] = Decimal::format($runningDiscount - $allocated);
                $allocated = $runningDiscount;

                $consumptions = $line['consumptions'];
                unset($line['consumptions']);
                $item = $order->items()->create($line);
                $reference = OrderInventoryManifest::describeLine($item->id, $line, $line['extras'], $consumptions);
                if ($reference === null) {
                    $this->reject('items', 'No se pudo verificar el consumo que se registra en este ticket.');
                }

                $manifest[] = $reference;
                $item->consumptions()->createMany($consumptions);
            }
            $order->inventoryManifest()->create(['snapshot' => ['version' => 1, 'lines' => $manifest]]);

            foreach ($ingredients as $id => $amount) {
                InventoryMovement::create([
                    'ingredient_id' => $id,
                    'user_id' => $userId,
                    'type' => 'venta',
                    'quantity' => Decimal::format($amount),
                    'reason' => "Venta POS | Ticket #{$order->id}",
                ]);
            }

            if ($customer) {
                VipPointLedger::postSale($customer, $order, $userId);
            }
            Product::refreshRecipeStock(array_keys($ingredients));

            return $order;
        });
    }

    private function discountCents(int $subtotal, int $percent): int
    {
        // HALF_UP sobre el importe del descuento, una vez por ticket.
        return intdiv($subtotal * $percent + 50, 100);
    }

    private function buildCart(array $items): array
    {
        $products = Product::whereKey(array_column($items, 'product_id'))
            ->orderBy('id')->lockForUpdate()->with(['ingredients', 'extras.ingredients'])->get()->keyBy('id');

        $lines = $manual = $ingredients = [];
        $total = 0;

        foreach ($items as $item) {
            $product = $products->get((int) $item['product_id']);

            if (! $product || ! $product->active) {
                $this->reject('items', 'Uno de los productos ya no existe o no está activo.');
            }

            $quantity = (int) $item['quantity'];
            $base = Decimal::hundredths($product->price, Decimal::MAX_PRICE);

            if ($base === null) {
                $this->reject('items', "El producto {$product->name} tiene un precio inválido.");
            }

            $consumptions = [];
            if ($product->use_dynamic_stock) {
                if ($product->ingredients->isEmpty()) {
                    $this->reject('items', "El producto {$product->name} necesita una receta válida.");
                }

                $this->addConsumption($product->ingredients, $quantity, null, $ingredients, $consumptions);
            } else {
                $manual[$product->id] = ($manual[$product->id] ?? 0) + $quantity;
            }

            $extraIds = array_map('intval', array_column($item['extras'] ?? [], 'id'));
            if (count($extraIds) !== count(array_unique($extraIds))) {
                $this->reject('items', 'Selecciona cada extra una sola vez por línea.');
            }

            $extras = [];
            $unit = $base;
            foreach ($extraIds as $id) {
                $matches = $product->extras->where('id', $id);
                $extra = $matches->first();

                if ($matches->count() !== 1 || ! $extra->active || ! $extra->pivot->active) {
                    $this->reject('items', "Uno de los extras no está disponible para {$product->name}.");
                }

                $price = Decimal::hundredths($extra->pivot->price, Decimal::MAX_PRICE);
                if ($price === null) {
                    $this->reject('items', "El extra {$extra->name} tiene un precio inválido.");
                }

                $unit += $price;
                $extras[] = ['id' => $extra->id, 'name' => $extra->name, 'price' => Decimal::format($price)];
                $this->addConsumption($extra->ingredients, $quantity, $extra->id, $ingredients, $consumptions);
            }

            if ($unit > intdiv(Decimal::MAX_AMOUNT - $total, $quantity)) {
                $this->reject('items', 'El total del ticket supera el importe permitido.');
            }

            $subtotal = $unit * $quantity;
            $total += $subtotal;
            $lines[] = [
                'product_id' => $product->id,
                'product_name' => $product->name,
                'quantity' => $quantity,
                'unit_price' => Decimal::format($base),
                'subtotal' => Decimal::format($subtotal),
                'extras' => $extras ?: null,
                'manual_stock_units' => $product->use_dynamic_stock ? 0 : $quantity,
                'consumptions' => $consumptions,
            ];
        }

        return [$lines, $products, $manual, $ingredients, $total];
    }

    private function addConsumption(
        Collection $recipe,
        int $units,
        ?int $extraId,
        array &$required,
        array &$snapshots
    ): void {
        if ($recipe->pluck('id')->duplicates()->isNotEmpty()) {
            $this->reject('items', 'Hay ingredientes duplicados en una receta del carrito.');
        }

        foreach ($recipe as $ingredient) {
            $perUnit = Decimal::hundredths($ingredient->pivot->quantity);
            $alreadyNeeded = $required[$ingredient->id] ?? 0;

            if (! $perUnit) {
                $this->reject('items', "La receta tiene una cantidad inválida para {$ingredient->name}.");
            }

            if ($units > intdiv(Decimal::MAX_AMOUNT - $alreadyNeeded, $perUnit)) {
                $this->reject('items', "Inventario insuficiente de {$ingredient->name} para esta venta.");
            }

            $amount = $perUnit * $units;
            $required[$ingredient->id] = $alreadyNeeded + $amount;
            $snapshots[] = [
                'ingredient_id' => $ingredient->id,
                'extra_id' => $extraId,
                'ingredient_name' => $ingredient->name,
                'unit' => $ingredient->unit,
                'quantity' => Decimal::format($amount),
            ];
        }
    }

    private function reserveStock(Collection $products, array $manual, array $required): void
    {
        ksort($manual, SORT_NUMERIC);
        foreach ($manual as $id => $units) {
            $product = $products->get($id);
            $stock = filter_var($product->stock, FILTER_VALIDATE_INT);

            if ($stock === false || $stock < $units || ! Product::whereKey($id)
                ->where('active', true)
                ->where('use_dynamic_stock', false)
                ->where('stock', '>=', $units)
                ->decrement('stock', $units)) {
                $this->reject('items', "Inventario insuficiente de {$product->name}.");
            }
        }

        $ingredients = Ingredient::whereKey(array_keys($required))
            ->orderBy('id')->lockForUpdate()->get();

        if ($ingredients->count() !== count($required)) {
            $this->reject('items', 'Un ingrediente de la venta ya no está disponible.');
        }

        foreach ($ingredients as $ingredient) {
            $balance = $ingredient->inventoryBalance();
            $amount = Decimal::format($required[$ingredient->id]);

            if ($balance === null) {
                $this->reject('items', "Revisa el estado y las existencias de {$ingredient->name}.");
            }

            if ($balance->isLessThan($amount) || ! Ingredient::whereKey($ingredient->id)
                ->where('active', true)
                ->where('current_quantity', '>=', $amount)
                ->update(['current_quantity' => (string) $balance->minus($amount)])) {
                $this->reject('items', "Inventario insuficiente de {$ingredient->name}.");
            }
        }
    }

    private function salePoints(?Customer $customer, string $method, int $total): array
    {
        if ($customer === null || $total === 0) {
            return [0, 0];
        }

        if ($method === 'puntos') {
            $value = Setting::vipPointValueInCents();
            if (! $value) {
                $this->reject('payment_method', 'Solicita al administrador revisar el valor de los puntos VIP.');
            }

            $used = intdiv($total + $value - 1, $value);
            if ($customer->points < $used) {
                $this->reject('customer_id', "Saldo de puntos insuficiente. Se requieren {$used} puntos.");
            }

            return [0, $used];
        }

        if (! $customer->earn_points) {
            return [0, 0];
        }

        $threshold = Decimal::hundredths(Setting::where('key', 'vip_money_for_point')->value('value') ?? '10');
        if ($threshold === null || $threshold < 100) {
            $this->reject('payment_method', 'Solicita al administrador revisar la configuración de acumulación VIP.');
        }

        $earned = intdiv($total, $threshold);
        if ($earned > 0 && $customer->points > Customer::MAX_POINTS - $earned) {
            $this->reject('customer_id', 'No se pudo abonar el saldo VIP. Solicita una revisión del cliente.');
        }

        return [$earned, 0];
    }

    private function reject(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}

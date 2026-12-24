<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\Ingredient;
use App\Models\InventoryMovement;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\VipPointMovement;
use App\Support\BusinessTime;
use Illuminate\Support\Facades\DB;

final class ExecutiveOperations
{
    public const ROUTES = [
        'inventory' => ['inventario', 'Inventario', 'Insumos disponibles y movimientos de almacén.'],
        'products' => ['productos', 'Productos', 'Demanda por producto y disponibilidad del catálogo.'],
        'vip' => ['clientes-vip', 'Clientes VIP', 'Frecuencia de compra, canjes y movimientos de puntos.'],
        'general' => ['general', 'General', 'Resultados de ventas, conciliación, almacén y clientes.'],
    ];

    public function run(string $report, array $range, bool $details): array
    {
        return match ($report) {
            'inventory' => $this->inventory($range, $details),
            'products' => $this->products($range, $details),
            'vip' => $this->vip($range, $details),
        };
    }

    private function inventory(array $range, bool $details): array
    {
        $labels = [
            'entrada' => 'Entradas', 'venta' => 'Ventas POS', 'devolucion' => 'Devoluciones',
            'reactivacion' => 'Reactivaciones', 'merma' => 'Mermas',
        ];
        $movements = InventoryMovement::forLedger()->with(
            $details ? ['ingredient', 'user', 'orderStateChange'] : ['orderStateChange']
        )->whereBetween('created_at', $this->dates($range))->latest()->orderByDesc('id')->get();
        $counts = $movements->countBy(fn ($movement) => $movement->display_type);
        $metrics = [
            'events' => $this->metric('Eventos de almacén', $movements->count(), 'count', 'Movimientos de insumos y mermas de ticket'),
            'returns' => $this->metric('Devoluciones de insumos', $counts->get('devolucion', 0), 'count', 'Entradas vinculadas a cancelaciones'),
            'losses' => $this->metric('Mermas registradas', $counts->get('merma', 0), 'count', 'Incluye las mermas auditadas por ticket'),
        ];
        if (! $details) {
            return ['metrics' => $metrics];
        }

        $detail = $range['detail'] ?? null;
        $ingredients = Ingredient::orderBy('name')->get();
        $emptyStock = $ingredients->filter(fn ($item) => $item->active && $item->availableHundredths() === 0);
        $movementType = ['returns' => 'devolucion', 'losses' => 'merma'][$detail] ?? null;
        if ($movementType) {
            $movements = $movements->where('display_type', $movementType)->values();
        }
        $metrics['empty'] = $this->metric('Insumos activos agotados', $emptyStock->count(), 'count', 'Existencias al generar el reporte', false);

        return [
            'metrics' => $metrics,
            'observation' => "{$emptyStock->count()} insumo(s) activo(s) están agotados al generar el reporte. "
                .'Los movimientos se filtran por fecha. Una merma de ticket conserva el consumo de venta y figura sin cantidad adicional.',
            'chart' => $this->chart('Actividad por movimiento', 'count', collect($labels)->map(fn ($label, $key) => [$label, $counts->get($key, 0)])->values()->all()),
            'tables' => [
                $this->table('Existencias actuales', ['Insumo', 'Unidad', 'Saldo actual', 'Estado'], ($detail === 'empty' ? $emptyStock->values() : $ingredients)->map(fn ($item) => [
                    $item->name, $item->unit, $item->current_quantity, $item->active ? 'Activo' : 'Inactivo',
                ])->all(), [2 => 'quantity'], ['empty']),
                $this->table('Movimientos del periodo', ['Fecha', 'Insumo o ticket', 'Movimiento', 'Variación', 'Unidad', 'Responsable', 'Motivo'], $movements->map(function ($move) use ($labels) {
                    $type = $move->display_type;
                    $event = $move->orderStateChange;
                    $factor = in_array($type, ['entrada', 'devolucion'], true) ? 1 : -1;

                    return [
                        $move->created_at->format('d/m/Y H:i'),
                        $move->ingredient?->name ?? ('Ticket #'.$event?->order_id),
                        $labels[$type] ?? $type,
                        $move->quantity === null ? null : $move->quantity * $factor,
                        $move->ingredient?->unit ?? '',
                        $move->user?->name ?? 'Usuario histórico',
                        $event?->reason ?? $move->reason,
                    ];
                })->all(), [3 => 'quantity'], ['events', 'returns', 'losses']),
            ],
        ];
    }

    private function products(array $range, bool $details): array
    {
        $historicalName = "COALESCE(order_items.product_name, products.name, 'Producto histórico')";
        $completedLines = DB::table('order_items')->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->leftJoin('products', 'products.id', '=', 'order_items.product_id')
            ->where('orders.status', 'completado')->whereBetween('orders.created_at', $this->dates($range));
        $netSales = OrderItem::NET_SALES_SQL;
        $sales = (clone $completedLines)
            ->selectRaw("{$historicalName} AS historical_name")
            ->selectRaw("SUM(order_items.quantity) as units, {$netSales} as amount")
            ->groupByRaw($historicalName)->orderByDesc('units')->orderBy('historical_name')->get();
        $metrics = [
            'units' => $this->metric('Unidades vendidas', (int) $sales->sum('units'), 'count', 'Tickets completados del periodo'),
            'amount' => $this->metric('Valor de líneas vendidas', (float) $sales->sum('amount'), 'money', 'Importes tras descuentos, incluidos canjes'),
            'sold' => $this->metric('Referencias con ventas', $sales->count(), 'count', 'Agrupadas por nombre del ticket'),
        ];
        if (! $details) {
            return ['metrics' => $metrics];
        }

        $catalogue = Product::with(['category', 'ingredients'])->orderBy('name')->get();
        $emptyStock = $catalogue->filter(fn ($item) => $item->active && $item->calculated_stock === 0)->values();
        $metrics['zero'] = $this->metric('Productos activos agotados', $emptyStock->count(),
            'count', 'Cero unidades disponibles al generar', false);
        $categories = $catalogue->groupBy(fn ($item) => $item->category?->name ?? 'Sin categoría')
            ->map(fn ($products, $category) => [$category, $products->where('active', true)->count(),
                $products->filter(fn ($item) => $item->active && $item->calculated_stock === 0)->count()])->values()->all();
        $categoryLabel = "COALESCE(categories.name, 'Sin categoría verificable')";
        $salesByCategory = $completedLines->leftJoin('categories', 'categories.id', '=', 'products.category_id')
            ->selectRaw("{$categoryLabel} AS category, SUM(order_items.quantity) as units, {$netSales} as amount")
            ->groupByRaw($categoryLabel)->orderByDesc('units')->get();
        $leader = $sales->first();
        $observation = $leader
            ? "La mayor rotación del periodo fue {$leader->historical_name}, con {$leader->units} unidad(es)."
            : 'No hay ventas de productos completadas en este periodo.';

        return [
            'metrics' => $metrics,
            'observation' => $observation.' La categoría y las unidades disponibles describen el catálogo actual. El stock por receta puede compartir insumos entre productos.',
            'chart' => $this->chart('Productos más vendidos · unidades', 'count', $sales->take(8)->map(fn ($row) => [$row->historical_name, (int) $row->units])->all()),
            'tables' => [
                $this->table('Ventas por producto', ['Producto histórico', 'Unidades', 'Valor operado'], $sales->map(fn ($row) => [
                    $row->historical_name, (int) $row->units, (float) $row->amount,
                ])->all(), [1 => 'count', 2 => 'money'], ['sold']),
                $this->table('Ventas por categoría actual', ['Categoría', 'Unidades', 'Valor operado'], $salesByCategory->map(fn ($row) => [
                    $row->category, (int) $row->units, (float) $row->amount,
                ])->all(), [1 => 'count', 2 => 'money']),
                $this->table('Categorías actuales', ['Categoría', 'Activos', 'Agotados activos'], $categories, [1 => 'count', 2 => 'count']),
                $this->table('Disponibilidad actual', ['Producto', 'Categoría', 'Inventario', 'Unidades', 'Estado'], (($range['detail'] ?? null) === 'zero' ? $emptyStock : $catalogue)->map(fn ($item) => [
                    $item->name, $item->category?->name ?? 'Sin categoría', $item->use_dynamic_stock ? 'Por receta' : 'Manual',
                    $item->calculated_stock, $item->active ? 'Activo' : 'Inactivo',
                ])->all(), [3 => 'count'], ['zero']),
            ],
        ];
    }

    private function vip(array $range, bool $details): array
    {
        $orders = Order::query()->where('status', 'completado')->whereNotNull('customer_id')
            ->whereBetween('created_at', $this->dates($range))->get(['customer_id', 'total', 'points_earned', 'points_used']);
        $byCustomer = $orders->groupBy('customer_id');
        $metrics = [
            'buyers' => $this->metric('Clientes con compras', $byCustomer->count(), 'count', 'Clientes VIP con tickets completados'),
            'earned' => $this->metric('Puntos ganados', (int) $orders->sum('points_earned'), 'count', 'Ganados en tickets completados'),
            'used' => $this->metric('Puntos usados', (int) $orders->sum('points_used'), 'count', 'Canjeados en tickets completados'),
        ];
        if (! $details) {
            return ['metrics' => $metrics];
        }

        $customers = Customer::orderBy('name')->get()->keyBy('id');
        $activeCustomers = $customers->where('active', true);
        $metrics['active'] = $this->metric('Clientes VIP activos', $activeCustomers->count(), 'count', 'Estado registrado al generar', false);
        $customersWithSales = $byCustomer->map(fn ($tickets, $id) => [
            $customers->get($id)?->name ?? 'Cliente histórico #'.$id, $tickets->count(), (float) $tickets->sum('total'),
            (int) $tickets->sum('points_earned'), (int) $tickets->sum('points_used'),
        ])->sortByDesc(fn ($row) => $row[1])->values()->all();

        $ledger = VipPointMovement::with('user')->whereBetween('created_at', $this->dates($range))->latest()->orderByDesc('id')->get();

        return [
            'metrics' => $metrics,
            'observation' => "{$byCustomer->count()} cliente(s) VIP tienen compras completadas en estas fechas. "
                .'La bitácora muestra también ajustes, reversiones y movimientos históricos. Los saldos son los vigentes al generar.',
            'chart' => $this->chart('Actividad VIP · puntos', 'count', [
                ['Ganados en ventas', $metrics['earned']['value']], ['Canjeados en ventas', $metrics['used']['value']],
            ]),
            'tables' => [
                $this->table('Compras por cliente', ['Cliente', 'Tickets', 'Valor operado', 'Puntos ganados', 'Puntos usados'],
                    $customersWithSales, [1 => 'count', 2 => 'money', 3 => 'count', 4 => 'count'], ['buyers']),
                $this->table('Bitácora de puntos', ['Fecha', 'Cliente', 'Ticket', 'Tipo', 'Puntos', 'Saldo posterior', 'Responsable', 'Motivo'], $ledger->map(fn ($move) => [
                    $move->created_at->format('d/m/Y H:i'),
                    $customers->get($move->customer_id)?->name ?? 'Cliente histórico #'.$move->customer_id,
                    $move->order_id ? '#'.$move->order_id : '', ucfirst(str_replace('_', ' ', $move->type)),
                    $move->points, $move->balance_after, $move->user?->name ?? 'Usuario histórico', $move->reason,
                ])->all(), [4 => 'count', 5 => 'count']),
                $this->table('Saldos vigentes', ['Cliente', 'Puntos', 'Estado'], (($range['detail'] ?? null) === 'active' ? $activeCustomers : $customers)->map(fn ($customer) => [
                    $customer->name, $customer->points, $customer->active ? 'Activo' : 'Inactivo',
                ])->values()->all(), [1 => 'count'], ['active']),
            ],
        ];
    }

    public function general(array $range, array $sales, array $cash, bool $details): array
    {
        $vip = $this->vip($range, false)['metrics'];
        $metrics = [
            'income' => $this->metric('Ingresos reales', $sales['realIncome'], 'money', 'Ventas completadas en efectivo y tarjeta'),
            'orders' => $this->metric('Tickets completados', $sales['completedOrdersCount'], 'count', 'Ventas POS por fecha de creación'),
            'cash' => $this->metric('Flujo neto de efectivo', $cash['cashFlow'], 'money', 'Cobros menos salidas más movimientos de efectivo de los turnos seleccionados'),
            'vip' => $vip['buyers'],
        ];
        if (! $details) {
            return ['metrics' => $metrics];
        }

        $inventory = $this->inventory($range, false)['metrics'];
        $empty = Ingredient::where('active', true)->get()->filter(fn ($item) => $item->availableHundredths() === 0)->count();

        return [
            'metrics' => $metrics,
            'observation' => 'Ventas y clientes se consultan por creación del ticket, Caja por apertura del turno e inventario por movimiento. Los insumos agotados corresponden a las existencias actuales.',
            'chart' => $this->chart('Actividad por área · registros', 'count', [
                ['Tickets completados', $sales['completedOrdersCount']], ['Cortes', $cash['totalCuts']],
                ['Eventos de almacén', $inventory['events']['value']], ['Clientes con compras', $vip['buyers']['value']],
            ]),
            'tables' => [
                $this->table('Resumen por área', ['Área', 'Indicador', 'Importe MXN', 'Cantidad', 'Criterio'], [
                    ['Ventas', 'Ventas operadas', $sales['totalOperatedSales'], null, 'Efectivo + tarjeta + puntos'],
                    ['Ventas', 'Utilidad operativa estimada', $sales['operatingProfit'], null, 'Ingresos reales menos gastos activos del periodo'],
                    ['Caja', 'Diferencia de cierres', $cash['differenceTotal'], null, 'Cortes cerrados con conteo registrado'],
                    ['Caja', 'Pendiente de conteo', $cash['pendingExpectedTotal'], null, 'Efectivo esperado en cajas abiertas'],
                    ['Caja', 'Cortes registrados', null, $cash['totalCuts'], 'Por apertura del turno'],
                    ['Inventario', 'Eventos de almacén', null, $inventory['events']['value'], 'Movimientos y mermas de ticket'],
                    ['Inventario', 'Insumos activos agotados', null, $empty, 'Saldo actual igual a cero'],
                    ['Clientes VIP', 'Puntos usados', null, $vip['used']['value'], 'Canjes en tickets completados'],
                ], [2 => 'money', 3 => 'count']),
            ],
        ];
    }

    private function dates(array $range): array
    {
        return BusinessTime::range($range['startDate'], $range['endDate']);
    }

    private function metric(string $label, int|float|null $value, string $unit, string $note, bool $periodic = true): array
    {
        return compact('label', 'value', 'unit', 'note', 'periodic');
    }

    private function table(string $title, array $headings, array $rows, array $formats = [], array $indicators = []): array
    {
        return compact('title', 'headings', 'rows', 'formats', 'indicators');
    }

    private function chart(string $title, string $unit, array $rows): array
    {
        return compact('title', 'unit', 'rows');
    }
}

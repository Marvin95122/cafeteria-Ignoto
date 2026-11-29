<?php

namespace App\Support;

use Carbon\Carbon;

final class ExecutiveReport
{
    public const SALES_PROFIT_LABEL = 'Utilidad operativa estimada de todo el periodo';

    public const SALES_PROFIT_SCOPE = 'Ventas completadas en efectivo y tarjeta menos gastos activos de todo el periodo, independientemente del filtro de pago.';

    public static function previousRange(array $filters): array
    {
        $end = $filters['startDate']->copy()->subDay();
        $days = (int) $filters['startDate']->copy()->startOfDay()
            ->diffInDays($filters['endDate']->copy()->startOfDay());
        $start = $end->copy()->subDays($days);

        return [
            'startDate' => $start->startOfDay(),
            'endDate' => $end->endOfDay(),
            'periodLabel' => $start->format('d/m/Y').' - '.$end->format('d/m/Y'),
        ];
    }

    public static function presentation(string $report, array $current, array $previous, string $previousLabel, string $author): array
    {
        $sales = $report === 'sales';
        $comparison = $sales
            ? [
                'totalOperatedSales' => ['Ventas operadas', 'money'],
                'realIncome' => ['Ingresos reales', 'money'],
                'completedOrdersCount' => ['Tickets completados', 'count'],
                'operatingProfit' => [self::SALES_PROFIT_LABEL, 'money'],
            ]
            : [
                'cashFlow' => ['Flujo neto de efectivo', 'money'],
                'expensesTotal' => ['Gastos activos', 'money'],
                'totalCuts' => ['Cortes registrados', 'count'],
                'differenceTotal' => ['Diferencia de cierres', 'money'],
            ];

        $entries = [];
        foreach ($comparison as $key => [$label, $unit]) {
            $entries[] = self::comparisonRow($label, $unit, $current[$key], $previous[$key]);
        }

        $group = match ($current['groupBy']) {
            'dia' => 'Día',
            'anio' => 'Año',
            default => ucfirst($current['groupBy']),
        };
        $filters = [
            'Agrupación' => $group,
            $sales ? 'Estado · detalle' : 'Estado' => ucfirst($current['statusFilter']),
        ];
        if ($sales) {
            $filters['Medio de pago'] = ucfirst($current['paymentFilter']);
        }
        if ($current['search'] !== '') {
            $filters[$sales ? 'Búsqueda · detalle' : 'Búsqueda'] = $current['search'];
        }
        $filters['Zona de fechas'] = config('app.timezone');

        $metrics = $sales
            ? [
                ['Ventas operadas', $current['totalOperatedSales'], 'Efectivo + tarjeta + puntos'],
                ['Ingresos reales', $current['realIncome'], 'Efectivo + tarjeta'],
                [self::SALES_PROFIT_LABEL, $current['operatingProfit'], self::SALES_PROFIT_SCOPE],
                ['Ticket promedio', $current['averageTicket'], $current['completedOrdersCount'].' completados'],
            ]
            : [
                ['Efectivo esperado total', $current['expectedTotal'], 'Cortes abiertos y cerrados'],
                ['Efectivo contado', $current['actualTotal'], 'Esperado en cortes cerrados '.self::format($current['expectedClosedTotal'], 'money')],
                ['Pendiente de conteo', $current['pendingExpectedTotal'], $current['openCuts'].' turno(s) abierto(s)'],
                ['Diferencia acumulada', $current['differenceTotal'], 'Solo cierres con conteo'],
            ];

        $presentation = [
            'generatedBy' => $author,
            'generatedAt' => Carbon::now('America/Mexico_City')->format('d/m/Y H:i T'),
            'filterSummary' => $filters,
            'comparisonPeriod' => $previousLabel,
            'comparisonRows' => $entries,
            'metrics' => array_map(fn ($metric) => [
                'label' => $metric[0], 'value' => $metric[1], 'note' => $metric[2], 'unit' => 'money',
                'empty' => ($current['totalCuts'] ?? 0) > 0 ? 'Pendiente' : 'Sin cortes',
            ], $metrics),
        ];

        if ($sales) {
            $presentation['comparisonScope'] = self::SALES_PROFIT_SCOPE;
        }

        return $presentation;
    }

    public static function comparisonRow(string $label, string $unit, int|float|null $current, int|float|null $previous): array
    {
        $delta = $current === null || $previous === null ? null : round($current - $previous, 2);
        $percent = $previous > 0 && $delta !== null ? $delta / $previous : null;

        return compact('label', 'unit', 'current', 'previous', 'delta', 'percent');
    }

    public static function format(int|float|null $value, string $unit, bool $signed = false): string
    {
        if ($value === null) {
            return '—';
        }

        $prefix = $value < 0 ? '-' : ($signed && $value > 0 ? '+' : '');

        return $prefix.match ($unit) {
            'money' => '$'.number_format(abs($value), 2),
            'percent' => number_format(abs($value) * 100, 1).'%',
            'quantity' => rtrim(rtrim(number_format(abs($value), 2), '0'), '.'),
            default => number_format(abs($value)),
        };
    }
}

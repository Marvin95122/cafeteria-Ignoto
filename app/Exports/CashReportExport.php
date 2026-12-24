<?php

namespace App\Exports;

use App\Support\Decimal;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

class CashReportExport implements WithMultipleSheets
{
    private array $data;

    public function __construct(array $data)
    {
        $this->data = $data;
    }

    public function sheets(): array
    {
        return [
            ReportWorkbookSheets::summary($this->summaryRows(), $this->data, [
                'Efectivo esperado total',
                'Esperado en cortes cerrados',
                'Pendiente de conteo',
                'Efectivo contado',
                'Diferencia acumulada',
                'Ventas en efectivo',
                'Ventas con tarjeta',
                'Ventas con puntos',
                'Gastos activos',
                'Flujo neto de efectivo',
                'Reembolsos en efectivo',
                'Reembolsos con tarjeta',
                'Movimientos de efectivo',
                'Movimientos de tarjeta',
                'Saldo interno de tarjeta',
            ]),
            ReportWorkbookSheets::comparison($this->data),

            new SalesReportArraySheet(
                'Caja por periodo',
                ['Periodo', 'Esperado en cortes cerrados', 'Contado en cortes cerrados', 'Pendiente en cortes abiertos', 'Esperado total', 'Diferencia de cortes cerrados', 'Cortes cerrados', 'Cortes abiertos'],
                $this->cashByPeriodRows(),
                array_fill_keys(['B', 'C', 'D', 'E', 'F'], SalesReportArraySheet::MONEY),
                ['title' => 'Efectivo esperado y contado · MXN', 'columns' => ['B', 'C', 'D'], 'anchor' => 'J', 'end' => 'T']
            ),

            new SalesReportArraySheet(
                'Cortes',
                [
                    'Corte',
                    'Estado',
                    'Apertura',
                    'Cierre',
                    'Abrió',
                    'Cerró',
                    'Fondo inicial',
                    'Ventas efectivo',
                    'Ventas tarjeta',
                    'Ventas puntos',
                    'Gastos activos',
                    'Efectivo esperado',
                    'Efectivo contado',
                    'Diferencia',
                    'Tickets completados',
                    'Tickets cancelados',
                    'Gastos activos',
                    'Gastos cancelados',
                    'Correcciones',
                    'Notas',
                    'Movimientos efectivo',
                    'Movimientos tarjeta',
                    'Saldo interno de tarjeta',
                ],
                $this->cutRows(),
                array_fill_keys(['G', 'H', 'I', 'J', 'K', 'L', 'M', 'N', 'U', 'V', 'W'], SalesReportArraySheet::MONEY)
            ),

            new SalesReportArraySheet(
                'Mayores diferencias',
                ['Corte', 'Fecha apertura', 'Efectivo esperado', 'Efectivo contado', 'Diferencia', 'Abrió', 'Cerró'],
                $this->topDifferenceRows(),
                array_fill_keys(['C', 'D', 'E'], SalesReportArraySheet::MONEY)
            ),

            new SalesReportArraySheet(
                'Gastos por categoría',
                ['Categoría', 'Monto', 'Cantidad de gastos', 'Participación'],
                $this->expensesCategoryRows(),
                ['B' => SalesReportArraySheet::MONEY, 'D' => SalesReportArraySheet::PERCENT]
            ),

            new SalesReportArraySheet(
                'Correcciones',
                ['Fecha', 'Corte', 'Administrador', 'Campo', 'Valor anterior', 'Valor nuevo', 'Motivo'],
                $this->adjustmentRows()
            ),

            new SalesReportArraySheet(
                'Devoluciones de dinero',
                ['Confirmado', 'Registro', 'Ticket', 'Corte de origen', 'Turno de registro', 'Método', 'Importe', 'Responsable', 'Referencia'],
                $this->refundRows(),
                ['G' => SalesReportArraySheet::MONEY]
            ),
            new SalesReportArraySheet(
                'Movimientos de turno',
                ['Registro', 'Corte', 'Fecha', 'Operación', 'Concepto', 'Motivo', 'Responsable', 'Importe', 'Efectivo', 'Tarjeta'],
                $this->data['movementEntries']->map(fn ($entry) => [
                    '#'.$entry->id, '#'.$entry->cash_register_id, $entry->created_at->format('d/m/Y H:i:s'),
                    $entry->label(), $entry->concept, $entry->reason, $entry->user->name,
                    $entry->amount_cents / 100, $entry->delta('efectivo') / 100, $entry->delta('tarjeta') / 100,
                ])->all(),
                array_fill_keys(['H', 'I', 'J'], SalesReportArraySheet::MONEY)
            ),
        ];
    }

    private function money(float|int|null $value): float
    {
        return round((float) $value, 2);
    }

    private function percent(float|int|null $value): float
    {
        return (float) $value / 100;
    }

    private function moneyOrPending(float|int|null $value, bool $hasRecords = true): float|string
    {
        if ($value === null) {
            return $hasRecords ? 'Pendiente' : 'Sin cortes';
        }

        return $this->money($value);
    }

    private function summaryRows(): array
    {
        return [
            ['Reporte', 'Reporte de caja', 'Archivo generado desde Cafetería Ignoto'],
            ['Periodo analizado', $this->data['periodLabel'], 'Cortes por fecha de apertura; devoluciones por fecha de confirmación'],
            ['Generado por', $this->data['generatedBy'] ?? 'Sistema', 'Usuario que exportó el reporte'],
            ['Fecha de generación', $this->data['generatedAt'] ?? now()->format('d/m/Y H:i'), 'Fecha y hora de exportación'],

            ['Cortes registrados', $this->data['totalCuts'], $this->data['closedCuts'] . ' cerrados · ' . $this->data['openCuts'] . ' abiertos'],
            ['Efectivo esperado total', $this->money($this->data['expectedTotal']), 'Suma de cortes abiertos y cerrados'],
            ['Esperado en cortes cerrados', $this->money($this->data['expectedClosedTotal']), 'Base comparable con el efectivo contado'],
            ['Pendiente de conteo', $this->money($this->data['pendingExpectedTotal']), 'Efectivo esperado de cortes abiertos'],
            ['Efectivo contado', $this->moneyOrPending($this->data['actualTotal'], $this->data['totalCuts'] > 0), 'Solo cortes cerrados con conteo'],
            ['Diferencia acumulada', $this->moneyOrPending($this->data['differenceTotal'], $this->data['totalCuts'] > 0), 'Solo cortes cerrados con conteo'],

            ['Ventas en efectivo', $this->money($this->data['salesCashTotal']), 'Ventas completadas pagadas en efectivo'],
            ['Ventas con tarjeta', $this->money($this->data['salesCardTotal']), 'Ventas completadas pagadas con tarjeta'],
            ['Ventas con puntos', $this->money($this->data['salesPointsTotal']), 'Valor canjeado con puntos VIP'],

            ['Gastos activos', $this->money($this->data['expensesTotal']), 'Gastos activos asociados a los cortes'],
            ['Flujo neto de efectivo', $this->money($this->data['cashFlow']), 'Cobros en efectivo - salidas de caja + movimientos de efectivo'],
            ['Reembolsos en efectivo', $this->money((float) $this->data['cashRefundTotal']), 'Por fecha de confirmación; la salida pertenece al turno que pagó.'],
            ['Reembolsos con tarjeta', $this->money((float) $this->data['cardRefundTotal']), 'Por fecha de confirmación; reversión en terminal externa.'],

            ['Tickets completados', $this->data['completedOrdersCount'], 'Tickets completados dentro de los cortes'],
            ['Tickets cancelados', $this->data['cancelledOrdersCount'], 'Tickets cancelados dentro de los cortes'],

            ['Cortes con sobrante', $this->data['cutsWithPositiveDifference'], 'Diferencia mayor a cero'],
            ['Cortes con faltante', $this->data['cutsWithNegativeDifference'], 'Diferencia menor a cero'],
            ['Cortes sin diferencia', $this->data['cutsWithoutDifference'], 'Diferencia igual a cero'],

            ['Movimientos de efectivo', (float) $this->data['movementCash'], 'Efecto neto de ingresos, egresos, traspasos y reversos'],
            ['Movimientos de tarjeta', (float) $this->data['movementCard'], 'Efecto neto sobre el control interno'],
            ['Saldo interno de tarjeta', (float) $this->data['cardBalance'], 'Ventas completadas con tarjeta más movimientos'],
            ['Correcciones administrativas', $this->data['adjustmentsCount'], 'Cambios auditados en cortes'],
            ['Interpretación', $this->data['executiveSummary'], 'Resumen ejecutivo automático'],
        ];
    }

    private function cashByPeriodRows(): array
    {
        return collect($this->data['cashByPeriod'])
            ->map(fn ($row) => [
                $row['label'],
                $this->money($row['expected_closed']),
                $this->moneyOrPending($row['actual'], $row['cuts'] > 0),
                $this->money($row['pending_open']),
                $this->money($row['expected_total']),
                $this->moneyOrPending($row['difference'], $row['cuts'] > 0),
                $row['closed_cuts'],
                $row['open_cuts'],
            ])
            ->values()
            ->all();
    }

    private function cutRows(): array
    {
        return collect($this->data['cutRows'])
            ->map(fn ($row) => [
                '#' . $row['id'],
                strtoupper($row['status']),
                $row['opened_at'] ? $row['opened_at']->format('d/m/Y h:i A') : '',
                $row['closed_at'] ? $row['closed_at']->format('d/m/Y h:i A') : 'Caja abierta',
                $row['opened_by'],
                $row['closed_by'],
                $this->money($row['opening_amount']),
                $this->money($row['sales_cash']),
                $this->money($row['sales_card']),
                $this->money($row['sales_points']),
                $this->money($row['expenses_total']),
                $this->money($row['expected_cash']),
                $row['actual_cash'] !== null ? $this->money($row['actual_cash']) : 'Pendiente',
                $row['difference'] === null ? 'Pendiente' : $this->money($row['difference']),
                $row['completed_orders_count'],
                $row['cancelled_orders_count'],
                $row['active_expenses_count'],
                $row['cancelled_expenses_count'],
                $row['adjustments_count'],
                $row['notes'] ?? '',
                $row['movement_cash_cents'] / 100,
                $row['movement_card_cents'] / 100,
                $row['card_balance_cents'] / 100,
            ])
            ->values()
            ->all();
    }

    private function topDifferenceRows(): array
    {
        return collect($this->data['topDifferences'])
            ->map(fn ($row) => [
                '#' . $row['id'],
                $row['opened_at'] ? $row['opened_at']->format('d/m/Y h:i A') : '',
                $this->money($row['expected_cash']),
                $row['actual_cash'] !== null ? $this->money($row['actual_cash']) : 'Pendiente',
                $row['difference'] === null ? 'Pendiente' : $this->money($row['difference']),
                $row['opened_by'],
                $row['closed_by'],
            ])
            ->values()
            ->all();
    }

    private function expensesCategoryRows(): array
    {
        return collect($this->data['expensesByCategory'])
            ->map(fn ($row) => [
                $row['category'],
                $this->money($row['amount']),
                $row['count'],
                $this->percent($row['percentage']),
            ])
            ->values()
            ->all();
    }

    private function adjustmentRows(): array
    {
        return collect($this->data['recentAdjustments'])
            ->map(fn ($adjustment) => [
                $adjustment->created_at->format('d/m/Y h:i A'),
                '#' . $adjustment->cash_register_id,
                $adjustment->user->name ?? 'Usuario no disponible',
                $adjustment->field_name,
                $adjustment->old_value !== null && $adjustment->old_value !== '' ? $adjustment->old_value : 'Sin dato',
                $adjustment->new_value !== null && $adjustment->new_value !== '' ? $adjustment->new_value : 'Sin dato',
                $adjustment->reason,
            ])
            ->values()
            ->all();
    }

    private function refundRows(): array
    {
        return $this->data['refundEntries']->map(fn ($entry) => [
            $entry->created_at->format('d/m/Y H:i'),
            '#'.$entry->order_refund_id,
            '#'.$entry->refund->order_id,
            $entry->refund->order->cash_register_id,
            $entry->cash_register_id,
            ucfirst($entry->refund->method),
            $this->money((float) Decimal::format($entry->confirmed_cents)),
            $entry->user->name,
            $entry->reference ?? '',
        ])->all();
    }
}

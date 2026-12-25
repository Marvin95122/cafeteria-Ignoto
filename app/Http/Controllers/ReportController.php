<?php

namespace App\Http\Controllers;

use App\Support\BusinessTime;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Expense;
use Carbon\Carbon;
use App\Services\CashRegisterTotals;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Exports\SalesReportExport;
use Maatwebsite\Excel\Facades\Excel;
use Barryvdh\DomPDF\Facade\Pdf;
use App\Models\CashRegister;
use App\Models\CashRegisterAdjustment;
use App\Models\OrderRefundResolution;
use App\Exports\CashReportExport;
use App\Exports\ExecutiveOperationsExport;
use App\Services\ExecutiveOperations;
use App\Support\Decimal;
use App\Support\ExecutiveReport;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Validator;

class ReportController extends Controller
{
    public function index()
    {
        return view('reports.index');
    }

    public function operational(Request $request, ExecutiveOperations $reports, string $section)
    {
        return view('reports.operational', $this->operationalData($request, $reports, $section));
    }

    public function operationalExcel(Request $request, ExecutiveOperations $reports, string $section)
    {
        $data = $this->operationalData($request, $reports, $section);

        return Excel::download(new ExecutiveOperationsExport($data), $data['filename'].'.xlsx');
    }

    public function operationalPdf(Request $request, ExecutiveOperations $reports, string $section)
    {
        $data = $this->operationalData($request, $reports, $section);

        return $this->downloadPdf('reports.operational_pdf', $data, $data['filename'].'.pdf');
    }

    private function operationalData(Request $request, ExecutiveOperations $reports, string $section): array
    {
        $period = $request->input('period', 'mes');
        if (! in_array($period, ['hoy', 'semana', 'mes', 'bimestre', 'trimestre', 'semestre', 'anio', 'personalizado'], true)) {
            $period = 'mes';
        }
        [$start, $end] = $this->reportDates($request, $period);
        $range = ['startDate' => $start, 'endDate' => $end, 'statusFilter' => 'todas', 'search' => ''];
        $previousRange = array_replace($range, ExecutiveReport::previousRange($range));
        [$slug, $title, $description] = ExecutiveOperations::ROUTES[$section];
        $build = fn (array $dates, bool $details) => $section === 'general'
            ? $reports->general($dates, $this->salesSectionTotals($dates), $this->cashSectionTotals($dates), $details)
            : $reports->run($section, $dates, $details);
        $detail = $request->string('detail')->toString();
        $current = $build($range + ['detail' => $detail], true);
        $filterSummary = ['Zona de fechas' => config('app.timezone')];
        $indicators = array_merge(...array_column($current['tables'], 'indicators'));
        if (in_array($detail, $indicators, true)) {
            $current['tables'] = array_values(array_filter($current['tables'],
                fn ($table) => in_array($detail, $table['indicators'], true)));
            $filterSummary['Detalle'] = $current['metrics'][$detail]['label'];
        }
        $previous = $build($previousRange, false);
        $comparisonRows = [];
        foreach ($current['metrics'] as $key => $metric) {
            if ($metric['periodic']) {
                $comparisonRows[] = ExecutiveReport::comparisonRow(
                    $metric['label'], $metric['unit'], $metric['value'], $previous['metrics'][$key]['value']
                );
            }
        }

        $from = $start->toDateString();
        $to = $end->toDateString();

        return $current + [
            'section' => $section,
            'title' => $title,
            'heading' => match ($section) {
                'general' => 'Reporte general',
                'vip' => 'Reporte de clientes VIP',
                default => 'Reporte de '.mb_strtolower($title),
            },
            'description' => $description,
            'period' => $period,
            'from' => $from,
            'to' => $to,
            'periodLabel' => $start->format('d/m/Y').' - '.$end->format('d/m/Y'),
            'comparisonPeriod' => $previousRange['periodLabel'],
            'comparisonRows' => $comparisonRows,
            'filterSummary' => $filterSummary,
            'indicators' => $indicators,
            'generatedAt' => now()->format('d/m/Y H:i T'),
            'generatedBy' => $request->user()->name,
            'filename' => "Reporte_{$slug}_{$from}_{$to}",
        ];
    }

    public function sales(Request $request)
    {
        return view('reports.sales', $this->salesData($request, true));
    }

    public function salesExcel(Request $request)
    {
        $data = $this->salesData($request, false);

        $filename = 'Reporte_Ventas_' . $data['from'] . '_' . $data['to'] . '.xlsx';

        return Excel::download(new SalesReportExport($data), $filename);
    }

    public function salesPdf(Request $request)
    {
        $data = $this->salesData($request, false);

        $filename = 'Reporte_Ventas_' . $data['from'] . '_' . $data['to'] . '.pdf';

        return $this->downloadPdf('reports.sales_pdf', $data, $filename);
    }

    public function cash(Request $request)
    {
        return view('reports.cash', $this->cashData($request, true));
    }

    public function cashExcel(Request $request)
    {
        $data = $this->cashData($request, false);

        $filename = 'Reporte_Caja_' . $data['from'] . '_' . $data['to'] . '.xlsx';

        return Excel::download(new CashReportExport($data), $filename);
    }

    public function cashPdf(Request $request)
    {
        $data = $this->cashData($request, false);

        $filename = 'Reporte_Caja_' . $data['from'] . '_' . $data['to'] . '.pdf';

        return $this->downloadPdf('reports.cash_pdf', $data, $filename);
    }

    private function downloadPdf(string $view, array $data, string $filename)
    {
        $data['logoBase64'] = $this->reportLogoBase64();
        $pdf = Pdf::loadView($view, $data)->setPaper('a4', 'landscape');
        $pdf->render();
        $dompdf = $pdf->getDomPDF();
        $canvas = $dompdf->getCanvas();
        $font = $dompdf->getFontMetrics()->getFont('DejaVu Sans');
        $canvas->page_text($canvas->get_width() - 104, $canvas->get_height() - 24, 'Página {PAGE_NUM} de {PAGE_COUNT}', $font, 8);

        return $pdf->download($filename);
    }

    private function salesData(Request $request, bool $paginate): array
    {
        $filters = $this->resolveSalesFilters($request);
        $data = $this->buildSalesReportData($filters, $paginate);
        $range = ExecutiveReport::previousRange($filters);
        $previous = $this->salesSectionTotals($range, $filters['paymentFilter']);

        return $data + ExecutiveReport::presentation('sales', $data, $previous, $range['periodLabel'], $request->user()->name);
    }

    private function cashData(Request $request, bool $paginate): array
    {
        $filters = $this->resolveCashFilters($request);
        $data = $this->buildCashReportData($filters, $paginate);
        $range = ExecutiveReport::previousRange($filters);
        $previous = $this->cashSectionTotals(array_replace($filters, $range));

        return $data + ExecutiveReport::presentation('cash', $data, $previous, $range['periodLabel'], $request->user()->name);
    }

    private function cashSectionTotals(array $filters): array
    {
        $rows = $this->cashRegisterQuery($filters)->with(['expenses', 'orders.latestStateChange', 'movements'])->get()
            ->map(fn ($register) => CashRegisterTotals::for($register, $register->orders, $register->expenses) + ['status' => $register->status]);
        $counted = $rows->where('status', 'cerrada')->whereNotNull('actual_cash');

        return [
            'cashFlow' => (float) Decimal::format($rows->sum('cash_flow_cents')),
            'expensesTotal' => (float) $rows->sum('total_expenses'),
            'totalCuts' => $rows->count(),
            'differenceTotal' => $counted->isEmpty() ? null : (float) $counted->sum('difference'),
            'pendingExpectedTotal' => (float) $rows->where('status', 'abierta')->sum('expected_cash'),
        ];
    }

    private function salesSectionTotals(array $range, string $payment = 'todos'): array
    {
        $orders = $this->completedOrdersQuery($range['startDate'], $range['endDate'], $payment)->get(['payment_method', 'total']);
        $expenses = (float) Expense::where('status', 'activo')->whereBetween('created_at', BusinessTime::range($range['startDate'], $range['endDate']))->sum('amount');
        $money = (float) $orders->whereIn('payment_method', ['efectivo', 'tarjeta'])->sum('total');

        return [
            'realIncome' => $money,
            'totalOperatedSales' => $money + (float) $orders->where('payment_method', 'puntos')->sum('total'),
            'completedOrdersCount' => $orders->count(),
            'operatingProfit' => $this->periodOperatingProfit($range['startDate'], $range['endDate'], $expenses),
        ];
    }

    private function completedOrdersQuery(Carbon $start, Carbon $end, string $payment): Builder
    {
        return Order::whereBetween('created_at', BusinessTime::range($start, $end))->where('status', 'completado')
            ->when($payment !== 'todos', fn ($query) => $query->where('payment_method', $payment));
    }

    private function periodOperatingProfit(Carbon $start, Carbon $end, float $activeExpenses): float
    {
        $monetaryIncome = $this->completedOrdersQuery($start, $end, 'todos')
            ->whereIn('payment_method', ['efectivo', 'tarjeta'])
            ->sum('total');

        return round($monetaryIncome - $activeExpenses, 2);
    }

    private function cashRegisterQuery(array $filters): Builder
    {
        $query = CashRegister::whereBetween('opened_at', BusinessTime::range($filters['startDate'], $filters['endDate']));
        if ($filters['statusFilter'] !== 'todas') {
            $query->where('status', $filters['statusFilter']);
        }
        if ($filters['search'] !== '') {
            $this->applyCashSearch($query, $filters['search']);
        }

        return $query;
    }

    private function searchText(Request $request): string
    {
        $search = $request->input('search');

        return is_string($search) ? trim($search) : '';
    }

    private function reportDates(Request $request, string $period): array
    {
        $today = Carbon::today();
        if ($period !== 'personalizado') {
            return $this->datesForQuickPeriod($period, $today);
        }

        $dates = Validator::make([
            'from' => $request->input('from', $today->copy()->startOfMonth()->toDateString()),
            'to' => $request->input('to', $today->toDateString()),
        ], [
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
        ], [
            'from.*' => 'Selecciona una fecha inicial válida.',
            'to.date_format' => 'Selecciona una fecha final válida.',
            'to.after_or_equal' => 'La fecha final debe ser igual o posterior a la inicial.',
            'to.required' => 'Selecciona la fecha final.',
        ])->validate();

        return [Carbon::parse($dates['from'])->startOfDay(), Carbon::parse($dates['to'])->endOfDay()];
    }

    private function resolveCashFilters(Request $request): array
    {
        $period = $request->input('period', 'mes');
        $groupBy = $request->input('group_by', 'dia');
        $statusFilter = $request->input('status', 'todas');
        $search = $this->searchText($request);

        $allowedPeriods = ['hoy', 'semana', 'mes', 'bimestre', 'trimestre', 'semestre', 'anio', 'personalizado'];
        $allowedGroups = ['dia', 'semana', 'mes', 'bimestre', 'trimestre', 'semestre', 'anio'];
        $allowedStatuses = ['todas', 'abierta', 'cerrada'];

        if (!in_array($period, $allowedPeriods, true)) {
            $period = 'mes';
        }

        if (!in_array($groupBy, $allowedGroups, true)) {
            $groupBy = 'dia';
        }

        if (!in_array($statusFilter, $allowedStatuses, true)) {
            $statusFilter = 'todas';
        }

        [$startDate, $endDate] = $this->reportDates($request, $period);

        return [
            'period' => $period,
            'groupBy' => $groupBy,
            'statusFilter' => $statusFilter,
            'search' => $search,
            'startDate' => $startDate,
            'endDate' => $endDate,
            'from' => $startDate->toDateString(),
            'to' => $endDate->toDateString(),
        ];
    }

    private function buildCashReportData(array $filters, bool $paginate): array
    {
        $startDate = $filters['startDate'];
        $endDate = $filters['endDate'];
        $statusFilter = $filters['statusFilter'];
        $search = $filters['search'];
        $groupBy = $filters['groupBy'];

        $cashRegistersQuery = $this->cashRegisterQuery($filters)
            ->with(['user', 'closedBy', 'expenses', 'orders.latestStateChange', 'adjustments.user', 'movements.user'])
            ->orderByDesc('opened_at');

        $cashRegisters = $paginate
            ? (clone $cashRegistersQuery)->paginate(10)->withQueryString()
            : (clone $cashRegistersQuery)->get();

        $allCashRegisters = (clone $cashRegistersQuery)->get();

        $cutRows = $allCashRegisters->map(function ($cashRegister) {
            return $this->cashRegisterReportRow($cashRegister);
        });

        $cashRegistersForTable = $paginate
            ? collect($cashRegisters->items())
            : $cashRegisters;

        $paginatedCutRows = $cashRegistersForTable->map(function ($cashRegister) {
            return $this->cashRegisterReportRow($cashRegister);
        });

        $totalCuts = $cutRows->count();
        $openCutRows = $cutRows->where('status', 'abierta');
        $closedCutRows = $cutRows->where('status', 'cerrada');
        $openCuts = $openCutRows->count();
        $closedCuts = $closedCutRows->count();
        $countedClosedRows = $closedCutRows->filter(fn ($row) => $row['actual_cash'] !== null);

        $openingTotal = (float) $cutRows->sum('opening_amount');
        $expectedTotal = (float) $cutRows->sum('expected_cash');
        $expectedClosedTotal = (float) $closedCutRows->sum('expected_cash');
        $pendingExpectedTotal = (float) $openCutRows->sum('expected_cash');
        $actualTotal = $countedClosedRows->isNotEmpty()
            ? (float) $countedClosedRows->sum('actual_cash')
            : null;
        $differenceTotal = $countedClosedRows->isNotEmpty()
            ? (float) $countedClosedRows->sum('difference')
            : null;

        $salesCashTotal = (float) $cutRows->sum('sales_cash');
        $salesCardTotal = (float) $cutRows->sum('sales_card');
        $salesPointsTotal = (float) $cutRows->sum('sales_points');
        $expensesTotal = (float) $cutRows->sum('expenses_total');

        $completedOrdersCount = (int) $cutRows->sum('completed_orders_count');
        $cancelledOrdersCount = (int) $cutRows->sum('cancelled_orders_count');
        $adjustmentsCount = (int) $cutRows->sum('adjustments_count');

        $cutsWithPositiveDifference = $cutRows->filter(fn ($row) => $row['difference'] > 0)->count();
        $cutsWithNegativeDifference = $cutRows->filter(fn ($row) => $row['difference'] < 0)->count();
        $cutsWithoutDifference = $cutRows->filter(fn ($row) => $row['difference'] !== null && $row['difference'] == 0)->count();

        $cashFlow = (float) Decimal::format($cutRows->sum('cash_flow_cents'));
        $refundQuery = OrderRefundResolution::with(['refund.order:id,cash_register_id', 'user:id,name'])
            ->where('kind', 'confirmado')->whereBetween('created_at', BusinessTime::range($startDate, $endDate));
        if ($statusFilter !== 'todas' || $search !== '') {
            $refundQuery->whereHas('cashRegister', function ($register) use ($statusFilter, $search) {
                if ($statusFilter !== 'todas') {
                    $register->where('status', $statusFilter);
                }
                if ($search !== '') {
                    $this->applyCashSearch($register, $search);
                }
            });
        }
        $refundEntries = $refundQuery->latest('created_at')->orderByDesc('order_refund_id')->get();
        $cashRefundTotal = Decimal::format($refundEntries->where('refund.method', 'efectivo')->sum('confirmed_cents'));
        $cardRefundTotal = Decimal::format($refundEntries->where('refund.method', 'tarjeta')->sum('confirmed_cents'));

        $cashByPeriod = $this->cashByPeriod($cutRows, $groupBy, $startDate, $endDate);

        $topDifferences = $cutRows
            ->filter(fn ($row) => $row['actual_cash'] !== null)
            ->sortByDesc(fn ($row) => abs($row['difference']))
            ->take(8)
            ->values();

        $recentAdjustments = CashRegisterAdjustment::with(['cashRegister', 'user'])
            ->whereIn('cash_register_id', $allCashRegisters->pluck('id'))
            ->latest()
            ->limit(12)
            ->get();

        $expensesByCategory = $this->cashExpensesByCategory($allCashRegisters, $expensesTotal);

        $cashStatusBreakdown = [
            [
                'label' => 'Abiertas',
                'count' => $openCuts,
            ],
            [
                'label' => 'Cerradas',
                'count' => $closedCuts,
            ],
        ];

        $executiveSummary = $this->makeCashExecutiveSummary(
            $totalCuts,
            $closedCuts,
            $openCuts,
            $expectedTotal,
            $expectedClosedTotal,
            $pendingExpectedTotal,
            $actualTotal,
            $differenceTotal,
            $salesCashTotal,
            $expensesTotal,
            $adjustmentsCount
        );

        $periodLabel = $startDate->format('d/m/Y') . ' - ' . $endDate->format('d/m/Y');

        return array_merge($filters, [
            'cashRegisters' => $cashRegisters,
            'cutRows' => $cutRows,
            'paginatedCutRows' => $paginatedCutRows,

            'totalCuts' => $totalCuts,
            'openCuts' => $openCuts,
            'closedCuts' => $closedCuts,

            'openingTotal' => $openingTotal,
            'expectedTotal' => $expectedTotal,
            'expectedClosedTotal' => $expectedClosedTotal,
            'pendingExpectedTotal' => $pendingExpectedTotal,
            'actualTotal' => $actualTotal,
            'differenceTotal' => $differenceTotal,

            'salesCashTotal' => $salesCashTotal,
            'salesCardTotal' => $salesCardTotal,
            'salesPointsTotal' => $salesPointsTotal,
            'expensesTotal' => $expensesTotal,

            'completedOrdersCount' => $completedOrdersCount,
            'cancelledOrdersCount' => $cancelledOrdersCount,
            'adjustmentsCount' => $adjustmentsCount,

            'cutsWithPositiveDifference' => $cutsWithPositiveDifference,
            'cutsWithNegativeDifference' => $cutsWithNegativeDifference,
            'cutsWithoutDifference' => $cutsWithoutDifference,

            'cashFlow' => $cashFlow,
            'movementEntries' => $allCashRegisters->flatMap(fn ($register) => $register->movements)->sortByDesc('id')->values(),
            'movementCash' => Decimal::format($cutRows->sum('movement_cash_cents')),
            'movementCard' => Decimal::format($cutRows->sum('movement_card_cents')),
            'cardBalance' => Decimal::format($cutRows->sum('card_balance_cents')),
            'refundEntries' => $refundEntries,
            'cashRefundTotal' => $cashRefundTotal,
            'cardRefundTotal' => $cardRefundTotal,
            'cashByPeriod' => $cashByPeriod,
            'topDifferences' => $topDifferences,
            'recentAdjustments' => $recentAdjustments,
            'expensesByCategory' => $expensesByCategory,
            'cashStatusBreakdown' => $cashStatusBreakdown,
            'executiveSummary' => $executiveSummary,
            'periodLabel' => $periodLabel,
        ]);
    }

    private function cashRegisterReportRow(CashRegister $cashRegister): array
    {
        $totals = CashRegisterTotals::for($cashRegister, $cashRegister->orders, $cashRegister->expenses);

        return [
            'id' => $cashRegister->id,
            'status' => $cashRegister->status,
            'opened_at' => $cashRegister->opened_at,
            'closed_at' => $cashRegister->closed_at,
            'opened_by' => $cashRegister->user->name ?? 'Usuario no disponible',
            'closed_by' => $cashRegister->closedBy->name ?? 'Sin cierre',
            'opening_amount' => (float) $cashRegister->opening_amount,
            'expected_cash' => (float) $totals['expected_cash'],
            'actual_cash' => $totals['actual_cash'] === null ? null : (float) $totals['actual_cash'],
            'difference' => $totals['difference'] === null ? null : (float) $totals['difference'],
            'sales_cash' => (float) $totals['sales_cash'],
            'cash_flow_cents' => $totals['cash_flow_cents'],
            'movement_cash_cents' => $totals['movement_cash_cents'],
            'movement_card_cents' => $totals['movement_card_cents'],
            'card_balance_cents' => $totals['card_balance_cents'],
            'sales_card' => (float) $totals['sales_card'],
            'sales_points' => (float) $totals['sales_points'],
            'expenses_total' => (float) $totals['total_expenses'],
            'completed_orders_count' => $totals['orders_count'],
            'cancelled_orders_count' => $totals['cancelled_orders_count'],
            'active_expenses_count' => $totals['expenses_count'],
            'cancelled_expenses_count' => $totals['cancelled_expenses_count'],
            'adjustments_count' => $cashRegister->adjustments->count(),
            'notes' => $cashRegister->notes,
        ];
    }

    private function cashByPeriod($cutRows, string $groupBy, Carbon $startDate, Carbon $endDate)
    {
        $emptyBucket = fn (string $label) => [
            'label' => $label,
            'expected_total' => 0,
            'expected_closed' => 0,
            'pending_open' => 0,
            'actual' => null,
            'difference' => null,
            'cuts' => 0,
            'closed_cuts' => 0,
            'open_cuts' => 0,
        ];

        $buckets = [];

        foreach ($this->periodBuckets($startDate, $endDate, $groupBy) as $key => $label) {
            $buckets[$key] = $emptyBucket($label);
        }

        foreach ($cutRows as $row) {
            $openedAt = Carbon::parse($row['opened_at']);
            $key = $this->groupKey($openedAt, $groupBy);

            if (!isset($buckets[$key])) {
                $buckets[$key] = $emptyBucket($this->groupLabel($openedAt, $groupBy));
            }

            $buckets[$key]['expected_total'] += (float) $row['expected_cash'];
            $buckets[$key]['cuts']++;

            if ($row['status'] === 'cerrada') {
                $buckets[$key]['expected_closed'] += (float) $row['expected_cash'];
                $buckets[$key]['closed_cuts']++;

                if ($row['actual_cash'] !== null) {
                    $buckets[$key]['actual'] = ($buckets[$key]['actual'] ?? 0) + (float) $row['actual_cash'];
                    $buckets[$key]['difference'] = ($buckets[$key]['difference'] ?? 0) + (float) $row['difference'];
                }
            } else {
                $buckets[$key]['pending_open'] += (float) $row['expected_cash'];
                $buckets[$key]['open_cuts']++;
            }
        }

        return collect($buckets)->values();
    }

    private function cashExpensesByCategory($cashRegisters, float $expensesTotal)
    {
        return $cashRegisters
            ->flatMap(fn ($cashRegister) => $cashRegister->expenses)
            ->where('status', 'activo')
            ->groupBy(fn ($expense) => $expense->category ?: 'Sin categoría')
            ->map(function ($items, $category) use ($expensesTotal) {
                $amount = (float) $items->sum('amount');

                return [
                    'category' => $category,
                    'amount' => $amount,
                    'count' => $items->count(),
                    'percentage' => $expensesTotal > 0 ? ($amount / $expensesTotal) * 100 : 0,
                ];
            })
            ->sortByDesc('amount')
            ->values();
    }

    private function makeCashExecutiveSummary(
        int $totalCuts,
        int $closedCuts,
        int $openCuts,
        float $expectedTotal,
        float $expectedClosedTotal,
        float $pendingExpectedTotal,
        ?float $actualTotal,
        ?float $differenceTotal,
        float $salesCashTotal,
        float $expensesTotal,
        int $adjustmentsCount
    ): string {
        $closedComparison = $actualTotal === null || $differenceTotal === null
            ? 'No hay cortes cerrados con conteo para comparar el efectivo.'
            : 'En los cortes cerrados, el efectivo esperado fue de $' . number_format($expectedClosedTotal, 2) .
                ', el contado fue de $' . number_format($actualTotal, 2) .
                ' y la diferencia fue de $' . number_format($differenceTotal, 2) . '.';

        $pendingText = $openCuts > 0
            ? 'El efectivo esperado de los cortes abiertos, $' . number_format($pendingExpectedTotal, 2) .
                ', permanece pendiente de conteo.'
            : 'No hay efectivo pendiente de conteo en cortes abiertos.';

        return "Durante el periodo seleccionado se registraron {$totalCuts} corte(s) de caja: {$closedCuts} cerrado(s) y {$openCuts} abierto(s). " .
            "El efectivo esperado total, considerando cortes abiertos y cerrados, fue de $" . number_format($expectedTotal, 2) . ". " .
            $closedComparison . ' ' . $pendingText .
            " Las ventas completadas en efectivo sumaron $" . number_format($salesCashTotal, 2) .
            " y los gastos activos sumaron $" . number_format($expensesTotal, 2) .
            ". Se registraron {$adjustmentsCount} corrección(es) administrativa(s) en los cortes consultados.";
    }

    private function applyCashSearch($query, string $search): void
    {
        $query->where(function ($subQuery) use ($search) {
            if (is_numeric($search)) {
                $subQuery->orWhere('id', (int) $search);
            }

            $subQuery->orWhereLike('notes', '%' . $search . '%')
                ->orWhereHas('user', function ($userQuery) use ($search) {
                    $userQuery->whereLike('name', '%' . $search . '%');
                })
                ->orWhereHas('closedBy', function ($userQuery) use ($search) {
                    $userQuery->whereLike('name', '%' . $search . '%');
                });
        });
    }

    private function resolveSalesFilters(Request $request): array
    {
        $period = $request->input('period', 'mes');
        $groupBy = $request->input('group_by', 'dia');
        $paymentFilter = $request->input('payment_method', 'todos');
        $statusFilter = $request->input('status', 'todos');
        $search = $this->searchText($request);

        $allowedPeriods = ['hoy', 'semana', 'mes', 'bimestre', 'trimestre', 'semestre', 'anio', 'personalizado'];
        $allowedGroups = ['dia', 'semana', 'mes', 'bimestre', 'trimestre', 'semestre', 'anio'];
        $allowedPayments = ['todos', 'efectivo', 'tarjeta', 'puntos'];
        $allowedStatuses = ['todos', 'completado', 'cancelado'];

        if (!in_array($period, $allowedPeriods, true)) {
            $period = 'mes';
        }

        if (!in_array($groupBy, $allowedGroups, true)) {
            $groupBy = 'dia';
        }

        if (!in_array($paymentFilter, $allowedPayments, true)) {
            $paymentFilter = 'todos';
        }

        if (!in_array($statusFilter, $allowedStatuses, true)) {
            $statusFilter = 'todos';
        }

        [$startDate, $endDate] = $this->reportDates($request, $period);

        return [
            'period' => $period,
            'groupBy' => $groupBy,
            'paymentFilter' => $paymentFilter,
            'statusFilter' => $statusFilter,
            'search' => $search,
            'startDate' => $startDate,
            'endDate' => $endDate,
            'from' => $startDate->toDateString(),
            'to' => $endDate->toDateString(),
        ];
    }

    private function datesForQuickPeriod(string $period, Carbon $today): array
    {
        return match ($period) {
            'hoy' => [
                $today->copy()->startOfDay(),
                $today->copy()->endOfDay(),
            ],

            'semana' => [
                $today->copy()->startOfWeek(),
                $today->copy()->endOfWeek(),
            ],

            'bimestre' => [
                $today->copy()->subMonth()->startOfMonth(),
                $today->copy()->endOfMonth(),
            ],

            'trimestre' => [
                $today->copy()->startOfQuarter(),
                $today->copy()->endOfQuarter(),
            ],

            'semestre' => [
                $today->copy()->month <= 6
                    ? $today->copy()->startOfYear()
                    : $today->copy()->month(7)->startOfMonth(),

                $today->copy()->month <= 6
                    ? $today->copy()->month(6)->endOfMonth()
                    : $today->copy()->endOfYear(),
            ],

            'anio' => [
                $today->copy()->startOfYear(),
                $today->copy()->endOfYear(),
            ],

            default => [
                $today->copy()->startOfMonth(),
                $today->copy()->endOfMonth(),
            ],
        };
    }

    private function buildSalesReportData(array $filters, bool $paginate): array
    {
        $startDate = $filters['startDate'];
        $endDate = $filters['endDate'];
        $paymentFilter = $filters['paymentFilter'];
        $statusFilter = $filters['statusFilter'];
        $search = $filters['search'];
        $groupBy = $filters['groupBy'];

        /*
        |--------------------------------------------------------------------------
        | Tickets para tabla
        |--------------------------------------------------------------------------
        */
        $ordersTableQuery = Order::with(['user', 'customer', 'items.product', 'canceller'])
            ->whereBetween('created_at', BusinessTime::range($startDate, $endDate));

        if ($statusFilter !== 'todos') {
            $ordersTableQuery->where('status', $statusFilter);
        }

        if ($paymentFilter !== 'todos') {
            $ordersTableQuery->where('payment_method', $paymentFilter);
        }

        if ($search !== '') {
            $this->applyTicketSearch($ordersTableQuery, $search);
        }

        $orders = $paginate
            ? $ordersTableQuery->latest()->paginate(12)->withQueryString()
            : $ordersTableQuery->latest()->get();

        /*
        |--------------------------------------------------------------------------
        | Ventas y cancelaciones
        |--------------------------------------------------------------------------
        */
        $baseCompletedQuery = $this->completedOrdersQuery($startDate, $endDate, $paymentFilter);

        $baseCancelledQuery = Order::whereBetween('created_at', BusinessTime::range($startDate, $endDate))
            ->where('status', 'cancelado');

        if ($paymentFilter !== 'todos') {
            $baseCancelledQuery->where('payment_method', $paymentFilter);
        }

        $completedOrders = (clone $baseCompletedQuery)->get();
        $cancelledOrders = (clone $baseCancelledQuery)->with(['user', 'canceller'])->latest()->get();

        $salesCash = (float) $completedOrders->where('payment_method', 'efectivo')->sum('total');
        $salesCard = (float) $completedOrders->where('payment_method', 'tarjeta')->sum('total');
        $salesPoints = (float) $completedOrders->where('payment_method', 'puntos')->sum('total');

        $cashOrdersCount = $completedOrders->where('payment_method', 'efectivo')->count();
        $cardOrdersCount = $completedOrders->where('payment_method', 'tarjeta')->count();
        $pointsOrdersCount = $completedOrders->where('payment_method', 'puntos')->count();

        $totalOperatedSales = $salesCash + $salesCard + $salesPoints;
        $realIncome = $salesCash + $salesCard;

        $completedOrdersCount = $completedOrders->count();

        $averageTicket = $completedOrdersCount > 0
            ? $totalOperatedSales / $completedOrdersCount
            : 0;

        $cancelledOrdersCount = $cancelledOrders->count();
        $cancelledOrdersAmount = (float) $cancelledOrders->sum('total');

        $cashReceived = (float) $completedOrders->where('payment_method', 'efectivo')->sum('cash_received');
        $cashChange = (float) $completedOrders->where('payment_method', 'efectivo')->sum('cash_change');

        $pointsEarned = (int) $completedOrders->sum('points_earned');
        $pointsUsed = (int) $completedOrders->sum('points_used');

        /*
        |--------------------------------------------------------------------------
        | Gastos
        |--------------------------------------------------------------------------
        */
        $expenses = Expense::with(['user', 'canceller'])
            ->whereBetween('created_at', BusinessTime::range($startDate, $endDate))
            ->latest()
            ->get();

        $activeExpenses = $expenses->where('status', 'activo');
        $cancelledExpenses = $expenses->where('status', 'cancelado');

        $expensesTotal = (float) $activeExpenses->sum('amount');
        $expensesCount = $activeExpenses->count();
        $cancelledExpensesCount = $cancelledExpenses->count();

        $operatingProfit = $this->periodOperatingProfit($startDate, $endDate, $expensesTotal);

        /*
        |--------------------------------------------------------------------------
        | Datos para análisis
        |--------------------------------------------------------------------------
        */
        $topProducts = $this->topProducts($startDate, $endDate, $paymentFilter, $totalOperatedSales);
        $salesByPeriod = $this->salesByPeriod($completedOrders, $groupBy, $startDate, $endDate);
        $expensesByCategory = $this->expensesByCategory($activeExpenses, $expensesTotal);
        $cancellationsByAction = $this->cancellationsByAction($cancelledOrders, $cancelledOrdersCount);

        $paymentBreakdown = $this->paymentBreakdown(
            $salesCash,
            $salesCard,
            $salesPoints,
            $cashOrdersCount,
            $cardOrdersCount,
            $pointsOrdersCount,
            $totalOperatedSales
        );

        $bestPayment = collect($paymentBreakdown)->sortByDesc('amount')->first();
        $bestProduct = $topProducts->first();

        $executiveSummary = $this->makeExecutiveSummary(
            $completedOrdersCount,
            $realIncome,
            $bestPayment,
            $bestProduct,
            $cancelledOrdersCount,
            $cancelledOrdersAmount,
            $operatingProfit
        );

        $periodLabel = $startDate->format('d/m/Y') . ' - ' . $endDate->format('d/m/Y');

        return array_merge($filters, [
            'orders' => $orders,
            'completedOrders' => $completedOrders,
            'cancelledOrders' => $cancelledOrders,
            'expenses' => $expenses,
            'activeExpenses' => $activeExpenses,
            'cancelledExpenses' => $cancelledExpenses,

            'salesCash' => $salesCash,
            'salesCard' => $salesCard,
            'salesPoints' => $salesPoints,

            'cashOrdersCount' => $cashOrdersCount,
            'cardOrdersCount' => $cardOrdersCount,
            'pointsOrdersCount' => $pointsOrdersCount,

            'totalOperatedSales' => $totalOperatedSales,
            'realIncome' => $realIncome,
            'completedOrdersCount' => $completedOrdersCount,
            'averageTicket' => $averageTicket,

            'cancelledOrdersCount' => $cancelledOrdersCount,
            'cancelledOrdersAmount' => $cancelledOrdersAmount,

            'cashReceived' => $cashReceived,
            'cashChange' => $cashChange,

            'pointsEarned' => $pointsEarned,
            'pointsUsed' => $pointsUsed,

            'expensesTotal' => $expensesTotal,
            'expensesCount' => $expensesCount,
            'cancelledExpensesCount' => $cancelledExpensesCount,
            'operatingProfit' => $operatingProfit,

            'topProducts' => $topProducts,
            'salesByPeriod' => $salesByPeriod,
            'expensesByCategory' => $expensesByCategory,
            'cancellationsByAction' => $cancellationsByAction,
            'paymentBreakdown' => $paymentBreakdown,
            'executiveSummary' => $executiveSummary,
            'periodLabel' => $periodLabel,
        ]);
    }

    private function topProducts(Carbon $startDate, Carbon $endDate, string $paymentFilter, float $totalOperatedSales)
    {
        $query = DB::table('order_items')
            ->join('orders', 'order_items.order_id', '=', 'orders.id')
            ->leftJoin('products', 'order_items.product_id', '=', 'products.id')
            ->select(
                DB::raw("COALESCE(order_items.product_name, products.name, 'Producto histórico') as name"),
                DB::raw('SUM(order_items.quantity) as total_sold'),
                DB::raw(OrderItem::NET_SALES_SQL.' as total_revenue')
            )
            ->where('orders.status', 'completado')
            ->whereBetween('orders.created_at', BusinessTime::range($startDate, $endDate));

        if ($paymentFilter !== 'todos') {
            $query->where('orders.payment_method', $paymentFilter);
        }

        return $query
            ->groupByRaw("COALESCE(order_items.product_name, products.name, 'Producto histórico')")
            ->orderByDesc('total_sold')
            ->limit(10)
            ->get()
            ->map(function ($item) use ($totalOperatedSales) {
                $item->total_sold = (int) $item->total_sold;
                $item->total_revenue = (float) $item->total_revenue;
                $item->percentage = $totalOperatedSales > 0
                    ? ($item->total_revenue / $totalOperatedSales) * 100
                    : 0;

                return $item;
            });
    }

    private function salesByPeriod($completedOrders, string $groupBy, Carbon $startDate, Carbon $endDate)
    {
        $buckets = [];

        foreach ($this->periodBuckets($startDate, $endDate, $groupBy) as $key => $label) {
            $buckets[$key] = [
                'label' => $label,
                'sales' => 0,
                'orders' => 0,
            ];
        }

        foreach ($completedOrders as $order) {
            $created = Carbon::parse($order->created_at);
            $key = $this->groupKey($created, $groupBy);

            if (!isset($buckets[$key])) {
                $buckets[$key] = [
                    'label' => $this->groupLabel($created, $groupBy),
                    'sales' => 0,
                    'orders' => 0,
                ];
            }

            $buckets[$key]['sales'] += (float) $order->total;
            $buckets[$key]['orders']++;
        }

        return collect($buckets)->values();
    }

    private function periodBuckets(Carbon $startDate, Carbon $endDate, string $groupBy): array
    {
        $buckets = [];
        $cursor = $startDate->copy()->startOfDay();

        while ($cursor->lte($endDate)) {
            $buckets[$this->groupKey($cursor, $groupBy)] = $this->groupLabel($cursor, $groupBy);

            $cursor = match ($groupBy) {
                'semana' => $cursor->copy()->startOfWeek()->addWeek(),
                'mes' => $cursor->copy()->startOfMonth()->addMonth(),
                'bimestre' => $cursor->copy()->startOfMonth()->addMonths($cursor->month % 2 === 0 ? 1 : 2),
                'trimestre' => $cursor->copy()->startOfQuarter()->addQuarter(),
                'semestre' => $cursor->copy()->startOfYear()->addMonths($cursor->month <= 6 ? 6 : 12),
                'anio' => $cursor->copy()->startOfYear()->addYear(),
                default => $cursor->copy()->addDay(),
            };
        }

        return $buckets;
    }

    private function groupKey(Carbon $date, string $groupBy): string
    {
        return match ($groupBy) {
            'semana' => $date->format('o') . '-S' . str_pad((string) $date->isoWeek(), 2, '0', STR_PAD_LEFT),
            'mes' => $date->format('Y-m'),
            'bimestre' => $date->format('Y') . '-B' . (int) ceil($date->month / 2),
            'trimestre' => $date->format('Y') . '-T' . $date->quarter,
            'semestre' => $date->format('Y') . '-S' . ($date->month <= 6 ? '1' : '2'),
            'anio' => $date->format('Y'),
            default => $date->toDateString(),
        };
    }

    private function groupLabel(Carbon $date, string $groupBy): string
    {
        return match ($groupBy) {
            'semana' => 'Sem. ' . $date->isoWeek() . ' ' . $date->format('Y'),
            'mes' => ucfirst($date->translatedFormat('M Y')),
            'bimestre' => 'Bim. ' . (int) ceil($date->month / 2) . ' ' . $date->format('Y'),
            'trimestre' => 'Trim. ' . $date->quarter . ' ' . $date->format('Y'),
            'semestre' => 'Semestre ' . ($date->month <= 6 ? '1' : '2') . ' ' . $date->format('Y'),
            'anio' => $date->format('Y'),
            default => $date->format('d/m'),
        };
    }

    private function expensesByCategory($activeExpenses, float $expensesTotal)
    {
        return $activeExpenses
            ->groupBy(fn ($expense) => $expense->category ?: 'Sin categoría')
            ->map(function ($items, $category) use ($expensesTotal) {
                $amount = (float) $items->sum('amount');

                return [
                    'category' => $category,
                    'amount' => $amount,
                    'count' => $items->count(),
                    'percentage' => $expensesTotal > 0 ? ($amount / $expensesTotal) * 100 : 0,
                ];
            })
            ->sortByDesc('amount')
            ->values();
    }

    private function cancellationsByAction($cancelledOrders, int $cancelledOrdersCount)
    {
        return $cancelledOrders
            ->groupBy(fn ($order) => $order->cancellation_action ?: 'Sin acción')
            ->map(function ($items, $action) use ($cancelledOrdersCount) {
                return [
                    'action' => $action,
                    'count' => $items->count(),
                    'amount' => (float) $items->sum('total'),
                    'percentage' => $cancelledOrdersCount > 0 ? ($items->count() / $cancelledOrdersCount) * 100 : 0,
                ];
            })
            ->sortByDesc('count')
            ->values();
    }

    private function paymentBreakdown(
        float $salesCash,
        float $salesCard,
        float $salesPoints,
        int $cashOrdersCount,
        int $cardOrdersCount,
        int $pointsOrdersCount,
        float $totalOperatedSales
    ): array {
        $payments = [
            [
                'key' => 'efectivo',
                'label' => 'Efectivo',
                'amount' => $salesCash,
                'count' => $cashOrdersCount,
                'emoji' => '💵',
                'class' => 'bg-green-50 text-green-700 border-green-100',
            ],
            [
                'key' => 'tarjeta',
                'label' => 'Tarjeta',
                'amount' => $salesCard,
                'count' => $cardOrdersCount,
                'emoji' => '💳',
                'class' => 'bg-blue-50 text-blue-700 border-blue-100',
            ],
            [
                'key' => 'puntos',
                'label' => 'Puntos',
                'amount' => $salesPoints,
                'count' => $pointsOrdersCount,
                'emoji' => '👑',
                'class' => 'bg-purple-50 text-purple-700 border-purple-100',
            ],
        ];

        return collect($payments)
            ->map(function ($payment) use ($totalOperatedSales) {
                $payment['percentage'] = $totalOperatedSales > 0
                    ? ($payment['amount'] / $totalOperatedSales) * 100
                    : 0;

                return $payment;
            })
            ->all();
    }

    private function makeExecutiveSummary(
        int $completedOrdersCount,
        float $realIncome,
        ?array $bestPayment,
        $bestProduct,
        int $cancelledOrdersCount,
        float $cancelledOrdersAmount,
        float $operatingProfit
    ): string {
        $paymentText = $bestPayment && $bestPayment['amount'] > 0
            ? "El método de pago predominante fue {$bestPayment['label']} con $" . number_format($bestPayment['amount'], 2) . "."
            : 'No hay un método de pago predominante en el periodo.';

        $productText = $bestProduct
            ? "El producto con mayor movimiento fue {$bestProduct->name}, con {$bestProduct->total_sold} unidad(es) vendida(s)."
            : 'No hay productos vendidos en el periodo.';

        return "Durante el periodo seleccionado se registraron {$completedOrdersCount} ticket(s) completados, con ingresos reales de $" .
            number_format($realIncome, 2) .
            ". {$paymentText} {$productText} Se registraron {$cancelledOrdersCount} ticket(s) cancelados por un monto de $" .
            number_format($cancelledOrdersAmount, 2) .
            ". La utilidad operativa estimada de todo el periodo fue de " .
            ExecutiveReport::format($operatingProfit, 'money') . ".";
    }

    private function applyTicketSearch($query, string $search): void
    {
        $query->where(function ($subQuery) use ($search) {
            if (is_numeric($search)) {
                $subQuery->orWhere('id', (int) $search);
            }

            $subQuery->orWhereLike('customer_name', '%' . $search . '%')
                ->orWhereHas('user', function ($userQuery) use ($search) {
                    $userQuery->whereLike('name', '%' . $search . '%');
                })
                ->orWhereHas('customer', function ($customerQuery) use ($search) {
                    $customerQuery->whereLike('name', '%' . $search . '%')
                        ->orWhereLike('phone', '%' . $search . '%');
                });
        });
    }

    private function reportLogoBase64(): ?string
    {
        $paths = [
            public_path(config('ignoto.logo')),
            public_path('img/logo-cafeteria.png'),
            public_path('images/logo-cafeteria.png'),
        ];

        foreach ($paths as $path) {
            if (file_exists($path)) {
                $type = pathinfo($path, PATHINFO_EXTENSION);
                $data = file_get_contents($path);

                return 'data:image/' . $type . ';base64,' . base64_encode($data);
            }
        }

        return null;
    }
}

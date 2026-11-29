<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\Expense;
use App\Models\InventoryMovement;
use App\Models\Order;
use App\Models\User;
use App\Support\ExecutiveReport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\CreatesSaleFixtures;
use Tests\TestCase;

class ExecutiveReportsTest extends TestCase
{
    use CreatesSaleFixtures, RefreshDatabase;

    private const RANGE = [
        'period' => 'personalizado',
        'from' => '2026-11-23',
        'to' => '2026-11-29',
        'group_by' => 'semana',
    ];

    #[DataProvider('reportNames')]
    public function test_web_pdf_and_excel_share_the_comparison_and_require_an_administrator(string $section): void
    {
        $this->createSaleFixtures();
        $this->createReportRecords();
        $route = 'reports.'.$section;
        $filters = self::RANGE;
        $manager = User::factory()->create(['role' => 'gerente', 'active' => true]);
        foreach ([$manager, $this->employee] as $user) {
            $this->actingAs($user);
            foreach ([$route, $route.'.pdf', $route.'.excel'] as $name) {
                $this->get(route($name, $filters))->assertForbidden();
            }
        }

        $admin = User::factory()->create(['role' => 'admin', 'active' => true]);
        $page = $this->actingAs($admin)->get(route($route, $filters))->assertOk()
            ->assertSee('Comparación con el periodo anterior')
            ->assertSee('16/11/2026 - 22/11/2026')
            ->assertSee('23/11/2026 - 29/11/2026');
        $comparison = $page->viewData('comparisonRows');
        $this->assertNotEmpty($comparison);
        $this->assertNotEmpty($page->viewData('metrics'));

        $pdf = $this->get(route($route.'.pdf', $filters))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $pdf->getContent());

        $xlsx = $this->get(route($route.'.excel', $filters))->assertOk()->assertDownload();
        $reader = new Xlsx;
        $reader->setIncludeCharts(true);
        $book = $reader->load($xlsx->baseResponse->getFile()->getPathname());

        try {
            $summary = $book->getSheetByName('Resumen');
            $numeric = $book->getSheetByName('Comparación');
            $this->assertNotNull($summary);
            $this->assertNotNull($numeric);
            $this->assertCount(1, $summary->getDrawingCollection());

            foreach ($comparison as $index => $metric) {
                $row = $index + 2;
                $this->assertSame($metric['label'], $numeric->getCell("A{$row}")->getValue());
                foreach (['B' => 'current', 'C' => 'previous', 'D' => 'delta', 'E' => 'percent'] as $column => $key) {
                    $value = $numeric->getCell($column.$row)->getValue();
                    if ($metric[$key] === null) {
                        $this->assertNull($value);
                    } else {
                        $this->assertIsNumeric($value);
                        $this->assertEqualsWithDelta($metric[$key], $value, 0.000001);
                    }
                }
            }
            $chartCount = array_sum(array_map(fn ($sheet) => $sheet->getChartCount(), $book->getAllSheets()));
            $this->assertSame(1, $chartCount);
        } finally {
            $book->disconnectWorksheets();
        }
    }

    public static function reportNames(): array
    {
        return array_map(fn ($item) => [$item], ['sales', 'cash', 'inventory', 'products', 'vip', 'general']);
    }

    public function test_sales_comparison_respects_the_payment_filter_and_keeps_search_scoped_to_the_table(): void
    {
        $this->createSaleFixtures();
        $this->createReportRecords();
        $admin = User::factory()->create(['role' => 'admin', 'active' => true]);

        $response = $this->actingAs($admin)->get(route('reports.sales', self::RANGE + [
            'payment_method' => 'tarjeta', 'search' => 'Texto que no coincide con ningún ticket',
        ]))->assertOk();
        $this->assertSame(0, $response->viewData('orders')->total());
        $this->assertSame(40.0, $response->viewData('realIncome'));
        $this->assertSame(40.0, $response->viewData('totalOperatedSales'));
        $comparison = collect($response->viewData('comparisonRows'))->firstWhere('label', 'Ingresos reales');
        $this->assertSame(20.0, $comparison['previous']);
        $this->assertSame(20.0, $comparison['delta']);
        $this->assertEquals(1, $comparison['percent']);
    }

    #[DataProvider('paymentFilters')]
    public function test_operating_profit_uses_the_whole_period_with_any_payment_filter(
        string $payment,
        float $currentIncome,
        float $previousIncome,
        float $currentSales,
        float $previousSales,
        int $ticketCount,
    ): void {
        $this->createSaleFixtures();
        $cashRegisterId = $this->createReportRecords()->cash_register_id;
        $admin = User::factory()->create(['role' => 'admin', 'active' => true]);

        foreach ([
            ['2026-11-23 16:00:00', 'efectivo', '60.50', 'completado'],
            ['2026-11-23 17:00:00', 'puntos', '17.75', 'completado'],
            ['2026-11-23 18:00:00', 'tarjeta', '99.99', 'cancelado'],
            ['2026-11-22 16:00:00', 'efectivo', '30.25', 'completado'],
            ['2026-11-22 17:00:00', 'puntos', '5.00', 'completado'],
            ['2026-11-30 16:00:00', 'efectivo', '80.00', 'completado'],
        ] as [$date, $method, $total, $status]) {
            Order::create([
                'total' => $total, 'status' => $status, 'payment_method' => $method,
                'user_id' => $this->employee->id, 'cash_register_id' => $cashRegisterId,
            ])->forceFill(['created_at' => $date])->save();
        }

        foreach ([
            ['2026-11-22 12:00:00', '5.00', 'activo'],
            ['2026-11-24 13:00:00', '99.99', 'cancelado'],
        ] as [$date, $amount, $status]) {
            Expense::create([
                'cash_register_id' => $cashRegisterId, 'user_id' => $this->employee->id,
                'description' => 'Gasto de prueba', 'category' => 'Insumos', 'amount' => $amount, 'status' => $status,
            ])->forceFill(['created_at' => $date])->save();
        }

        $filters = self::RANGE + ['payment_method' => $payment];
        $page = $this->actingAs($admin)->get(route('reports.sales', $filters))->assertOk()
            ->assertSeeText(ExecutiveReport::SALES_PROFIT_LABEL)
            ->assertSeeText('independientemente del filtro de pago')
            ->assertViewHas('operatingProfit', 90.50)
            ->assertViewHas('realIncome', $currentIncome)
            ->assertViewHas('totalOperatedSales', $currentSales)
            ->assertViewHas('completedOrdersCount', $ticketCount);
        $comparison = collect($page->viewData('comparisonRows'))->keyBy('label');
        $profit = $comparison[ExecutiveReport::SALES_PROFIT_LABEL];
        $this->assertSame(90.50, $profit['current']);
        $this->assertSame(45.25, $profit['previous']);
        $this->assertSame(45.25, $profit['delta']);
        $this->assertEquals(1, $profit['percent']);
        $this->assertSame($previousIncome, $comparison['Ingresos reales']['previous']);
        $this->assertSame($previousSales, $comparison['Ventas operadas']['previous']);

        $pdf = $this->get(route('reports.sales.pdf', $filters))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $pdf->getContent());

        $xlsx = $this->get(route('reports.sales.excel', $filters))->assertOk()->assertDownload();
        $previousBinder = Cell::getValueBinder();
        try {
            Cell::setValueBinder(new DefaultValueBinder);
            $book = (new Xlsx)->load($xlsx->baseResponse->getFile()->getPathname());
            $summary = collect($book->getSheetByName('Resumen')->toArray())->keyBy(0);
            $sheet = $book->getSheetByName('Comparación');
            $label = ExecutiveReport::SALES_PROFIT_LABEL;
            $this->assertSame(ExecutiveReport::SALES_PROFIT_SCOPE, $summary[$label][2]);
            foreach ([
                'Ventas operadas' => [$currentSales, $previousSales],
                'Ingresos reales' => [$currentIncome, $previousIncome],
                $label => [90.50, 45.25, 45.25, 1],
            ] as $metric => $expected) {
                $row = $comparison->keys()->search($metric, true) + 2;
                $this->assertSame($metric, $sheet->getCell("A{$row}")->getValue());
                foreach ($expected as $index => $value) {
                    $cell = $sheet->getCell([2 + $index, $row]);
                    $this->assertSame('n', $cell->getDataType());
                    $this->assertEquals($value, $cell->getValue());
                }
            }
        } finally {
            if (isset($book)) {
                $book->disconnectWorksheets();
            }
            Cell::setValueBinder($previousBinder);
        }
    }

    public static function paymentFilters(): array
    {
        return [
            'Todos' => ['todos', 100.50, 50.25, 118.25, 55.25, 3],
            'Efectivo' => ['efectivo', 60.50, 30.25, 60.50, 30.25, 1],
            'Tarjeta' => ['tarjeta', 40.0, 20.0, 40.0, 20.0, 1],
        ];
    }

    public function test_inventory_keeps_a_ticket_loss_as_an_event_with_no_second_quantity(): void
    {
        $this->createSaleFixtures();
        $current = $this->createReportRecords();
        $admin = User::factory()->create(['role' => 'admin', 'active' => true]);
        $event = $current->stateChanges()->create([
            'cash_register_id' => $current->cash_register_id, 'user_id' => $admin->id, 'version' => 1,
            'operation' => 'cancelacion', 'inventory_action' => 'merma', 'reason' => 'Merma auditada de prueba',
            'created_at' => '2026-11-24 12:00:00',
        ]);
        $event->forceFill(['created_at' => '2026-11-24 12:00:00'])->save();

        $response = $this->actingAs($admin)->get(route('reports.inventory', self::RANGE))->assertOk()
            ->assertSee('Merma auditada de prueba');
        $metrics = $response->viewData('metrics');
        $this->assertSame(2, $metrics['events']['value']);
        $this->assertSame(1, $metrics['losses']['value']);
        $rows = collect($response->viewData('tables')[1]['rows']);
        $merma = $rows->first(fn ($row) => $row[2] === 'Mermas');
        $this->assertNull($merma[3]);
        $this->assertDatabaseCount('inventory_movements', 1);
    }

    public function test_invalid_calendar_ranges_are_rejected_in_each_format_and_empty_ranges_have_no_percentage(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'active' => true]);
        $this->actingAs($admin);
        $invalid = ['period' => 'personalizado', 'from' => '2026-02-31', 'to' => '2026-03-01'];
        foreach (['reports.sales', 'reports.cash.pdf', 'reports.general.excel'] as $route) {
            $this->getJson(route($route, $invalid))->assertUnprocessable()->assertJsonValidationErrors('from');
        }
        $this->getJson(route('reports.vip', array_replace($invalid, ['from' => '2026-03-02'])))
            ->assertUnprocessable()->assertJsonValidationErrors('to');

        $response = $this->get(route('reports.products', self::RANGE))->assertOk()
            ->assertSee('Sin actividad para graficar en este periodo.');
        $this->assertSame([null, null, null], array_column($response->viewData('comparisonRows'), 'percent'));
    }

    public function test_monthly_series_keep_february_when_custom_range_starts_on_the_last_day_of_january(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'active' => true]);
        $report = $this->actingAs($admin)->get(route('reports.sales', [
            'period' => 'personalizado', 'from' => '2024-01-31', 'to' => '2024-03-01', 'group_by' => 'mes',
        ]))->assertOk();
        $this->assertCount(3, $report->viewData('salesByPeriod'));
    }

    private function createReportRecords(): Order
    {
        $register = CashRegister::firstOrFail();
        $register->forceFill(['opening_amount' => '750.00', 'opened_at' => '2026-11-23 09:00:00'])->save();
        $customer = $this->customer(50);
        $product = $this->manualProduct();
        $ingredient = $this->ingredient('Café de prueba', 0);

        $old = Order::create([
            'total' => '20.00', 'status' => 'completado', 'payment_method' => 'tarjeta',
            'user_id' => $this->employee->id, 'customer_id' => $customer->id, 'cash_register_id' => $register->id,
        ]);
        $old->forceFill(['created_at' => '2026-11-22 15:30:00'])->save();
        $current = Order::create([
            'total' => '40.00', 'status' => 'completado', 'payment_method' => 'tarjeta',
            'user_id' => $this->employee->id, 'customer_id' => $customer->id, 'cash_register_id' => $register->id,
            'points_earned' => 4, 'points_used' => 0,
        ]);
        $current->forceFill(['created_at' => '2026-11-23 15:30:00'])->save();
        $current->items()->create([
            'product_id' => $product->id, 'product_name' => 'Nombre histórico', 'quantity' => 2,
            'unit_price' => 20, 'subtotal' => 40,
        ]);
        $movement = InventoryMovement::create([
            'ingredient_id' => $ingredient->id, 'user_id' => $this->employee->id,
            'type' => 'venta', 'quantity' => 20, 'reason' => 'Consumo de prueba',
        ]);
        $movement->forceFill(['created_at' => '2026-11-24 12:00:00'])->save();
        $expense = Expense::create([
            'cash_register_id' => $register->id, 'user_id' => $this->employee->id,
            'description' => 'Gasto de prueba', 'category' => 'Insumos', 'amount' => '10.00', 'status' => 'activo',
        ]);
        $expense->forceFill(['created_at' => '2026-11-24 12:00:00'])->save();

        return $current;
    }
}

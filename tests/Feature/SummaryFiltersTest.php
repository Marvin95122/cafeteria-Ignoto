<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\InventoryMovement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\CreatesSaleFixtures;
use Tests\TestCase;

class SummaryFiltersTest extends TestCase
{
    use CreatesSaleFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createSaleFixtures();
        $this->actingAs(User::factory()->create(['role' => 'admin', 'active' => true]));
    }

    public function test_employee_cards_preserve_search_and_page_size_and_reset_page(): void
    {
        User::factory()->count(7)->create(['name' => 'Muestra', 'role' => 'empleado', 'active' => true]);
        User::factory()->create(['name' => 'Muestra', 'role' => 'gerente', 'active' => false]);
        $query = ['search' => 'Muestra', 'per_page' => 6];
        $response = $this->get(route('employees.index', $query + ['role' => 'empleado', 'page' => 2]));
        $response->assertOk()->assertViewHas('totalUsers', 8)->assertViewHas('employeeUsers', 7)
            ->assertViewHas('managerUsers', 1)->assertViewHas('inactiveUsers', 1)
            ->assertSee(route('employees.index', $query + ['status' => 'inactive']))
            ->assertSee('aria-current="true"', false);
        $this->assertCount(1, $response->viewData('employees'));
        $this->assertSame(7, $response->viewData('employees')->total());
        $this->get(route('employees.index', $query + ['status' => 'inactive']))
            ->assertViewHas('employees', fn ($users) => $users->total() === 1 && $users->first()->role === 'gerente');
    }

    public function test_category_cards_include_inactive_and_product_counts(): void
    {
        $this->manualProduct();
        Category::create(['name' => 'Bebidas de prueba', 'active' => false]);
        Category::create(['name' => 'Otros', 'active' => true]);
        foreach (['active', 'inactive', 'products'] as $status) {
            $this->get(route('categories.index', ['search' => 'prueba', 'status' => $status]))
                ->assertOk()->assertViewHas('totalCategories', 2)->assertViewHas('categoriesWithProducts', 1)
                ->assertViewHas('categories', fn ($rows) => $rows->total() === 1 && $rows->first()->active == ($status !== 'inactive'));
        }
    }

    public function test_points_preference_is_independent_of_vip_status(): void
    {
        $customer = $this->customer();
        $customer->update(['earn_points' => false]);
        $this->get(route('vip.index', ['status' => 'paused']))->assertOk()->assertViewHas('activeCustomers', 1)
            ->assertViewHas('earningCustomers', 0)->assertViewHas('customers', fn ($rows) => $rows->total() === 1);
        $this->get(route('vip.index', ['status' => 'earning']))->assertOk()->assertViewHas('customers', fn ($rows) => $rows->isEmpty());
        $this->actingAs($this->employee)->get(route('vip.index', ['status' => 'paused']))->assertForbidden();
    }

    public function test_report_cards_isolate_the_actual_rows_including_empty_stock_and_active_customers(): void
    {
        $this->manualProduct(1);
        $this->manualProduct(0, '9.50', 'Agotado');
        $this->manualProduct(0, '1.00', 'Inactivo')->update(['active' => false]);
        $this->ingredient('Disponible', 20);
        $item = $this->ingredient('Café', 0);
        $this->customer();
        foreach (['merma', 'entrada'] as $type) {
            InventoryMovement::create(['ingredient_id' => $item->id, 'user_id' => $this->employee->id,
                'quantity' => 2, 'type' => $type, 'reason' => 'Prueba de detalle']);
        }
        foreach ([['products', 'zero'], ['inventory', 'empty'], ['inventory', 'losses'], ['vip', 'active']] as [$report, $key]) {
            $page = $this->get(route('reports.'.$report, ['detail' => $key]))->assertOk()->assertSee('Ver todo el detalle');
            $tables = $page->viewData('tables');
            $this->assertCount(1, $tables);
            $this->assertCount(1, $tables[0]['rows']);
            $this->assertSame($page->viewData('metrics')[$key]['value'], count($tables[0]['rows']));
        }
        $this->get(route('reports.products.pdf', ['detail' => 'zero']))->assertOk()->assertDownload();
        $this->get(route('reports.products.excel', ['detail' => 'zero']))->assertOk()->assertDownload();
    }

    public function test_ledger_counts_follow_the_same_search_period_and_type_as_the_list(): void
    {
        $item = $this->ingredient('Avena', 100);
        foreach (['entrada', 'merma', 'venta'] as $type) {
            $movement = InventoryMovement::create(['ingredient_id' => $item->id, 'user_id' => $this->employee->id,
                'quantity' => 2, 'type' => $type, 'reason' => 'Prueba']);
            if ($type === 'venta') {
                $movement->created_at = now()->subDays(3);
                $movement->save();
            }
        }
        $this->get(route('inventory_movements.index', ['period' => 'today', 'search' => 'Avena', 'type' => 'merma']))
            ->assertOk()->assertViewHas('totalMovements', 2)->assertViewHas('entryMovements', 1)
            ->assertViewHas('lossMovements', 1)->assertViewHas('saleMovements', 0)
            ->assertViewHas('movements', fn ($rows) => $rows->total() === 1 && $rows->first()->type === 'merma');
    }
}

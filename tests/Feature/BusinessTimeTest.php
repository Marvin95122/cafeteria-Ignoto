<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\InventoryMovement;
use App\Models\Order;
use App\Models\User;
use App\Models\VipPointMovement;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Support\CreatesSaleFixtures;
use Tests\TestCase;

class BusinessTimeTest extends TestCase
{
    use CreatesSaleFixtures, RefreshDatabase;

    public function test_database_rejects_a_second_open_register_and_overwriting_the_closing_snapshot(): void
    {
        $this->createSaleFixtures();
        $register = CashRegister::sole();
        try {
            DB::transaction(fn () => $register->replicate()->save());
            $this->fail('La base aceptó dos turnos abiertos.');
        } catch (QueryException $error) {
            $this->assertSame(DB::getDriverName() === 'pgsql' ? '23505' : '23000', $error->getCode());
        }
        $closure = ['cash_register_id' => $register->id, 'actual_amount' => 0];
        $this->actingAs($this->employee)->postJson(route('cash_registers.close'), $closure)->assertForbidden();
        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->postJson(route('cash_registers.close'), $closure)->assertOk();
        $snapshot = $register->fresh()->closing_snapshot;
        $this->assertNotNull($snapshot);
        try {
            DB::transaction(fn () => DB::table('cash_registers')->where('id', $register->id)->update(['closing_snapshot' => null]));
            $this->fail('La base permitió borrar el cierre original.');
        } catch (QueryException $error) {
            $this->assertSame(DB::getDriverName() === 'pgsql' ? 'P0001' : '23000', $error->getCode());
        }
        $this->assertSame($snapshot, $register->fresh()->closing_snapshot);
    }

    public function test_mexico_midnight_separates_sales_months_and_preserves_the_whole_shift(): void
    {
        $this->assertSame('America/Mexico_City', date_default_timezone_get());
        if (DB::getDriverName() === 'pgsql') {
            $this->assertSame('UTC', DB::selectOne('SHOW TIMEZONE')->TimeZone);
        }

        $this->travelTo(Carbon::parse('2026-11-30 23:59:59'));
        $this->createSaleFixtures();
        $register = CashRegister::sole();
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $this->assertSame('2026-12-01 05:59:59', $register->getRawOriginal('opened_at'));
        $this->assertSame('2026-11-30 23:59:59', $register->opened_at->toDateTimeString());
        $milk = $this->ingredient('Leche', 500, 'ml');
        $product = $this->recipeProduct('Cortado', [$milk->id => 25]);
        $this->assertDatabaseHas('ingredient_product', [
            'ingredient_id' => $milk->id, 'created_at' => '2026-12-01 05:59:59',
        ]);
        $body = [
            'payment_method' => 'tarjeta', 'customer_id' => $this->customer()->id,
            'items' => [$this->line($product)],
        ];
        $this->postJson(route('pos.store'), $body)->assertOk();
        foreach ([Order::sole(), InventoryMovement::sole(), VipPointMovement::sole()] as $row) {
            $this->assertSame('2026-12-01 05:59:59', $row->getRawOriginal('created_at'));
            $this->assertSame('2026-11-30 23:59:59', $row->created_at->toDateTimeString());
        }
        $this->travelTo(Carbon::parse('2026-12-01 00:00:00'));
        $body['items'] = [$this->line($product, 2)];
        $this->postJson(route('pos.store'), $body)->assertOk();
        $this->assertDatabaseHas('orders', ['created_at' => '2026-12-01 06:00:00', 'total' => 20]);
        $this->get(route('dashboard'))->assertOk()->assertViewHas('ordersToday', 1)->assertViewHas('salesMonth', 20);
        $range = ['period' => 'personalizado', 'from' => '2026-11-30', 'to' => '2026-11-30'];
        $this->get(route('reports.sales', $range))->assertOk()->assertViewHas('realIncome', 10);
        $this->get(route('reports.sales', ['period' => 'mes']))->assertOk()->assertViewHas('realIncome', 20);
        $this->get(route('reports.sales', $range + ['search' => 'vip DE PRUEBA']))
            ->assertOk()->assertViewHas('orders', fn ($orders) => $orders->total() === 1);
        $this->postJson(route('cash_registers.close'), [
            'cash_register_id' => $register->id, 'actual_amount' => 0,
        ])->assertOk();
        $this->assertSame('2026-12-01 06:00:00', $register->fresh()->getRawOriginal('closed_at'));
        $this->get(route('reports.cash', $range))->assertOk()->assertViewHas('salesCardTotal', 30);
    }
}

<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\TestCase;

class Stage31MigrationTest extends TestCase
{
    public function test_upgrade_preserves_history_documents_openings_and_reverses_safely(): void
    {
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));

        $stage31 = [
            'database/migrations/2026_11_27_040000_create_order_inventory_manifests.php',
            'database/migrations/2026_11_27_050000_audit_vip_point_balances.php',
        ];
        $all = array_map(fn ($path) => 'database/migrations/'.basename($path), glob(database_path('migrations/*.php')));
        $prior = array_values(array_filter($all, fn ($path) => strcmp($path, $stage31[0]) < 0));
        $this->assertCount(31, $prior);
        $this->assertSame(0, Artisan::call('migrate', ['--path' => $prior, '--force' => true]), Artisan::output());

        $actor = User::factory()->create(['role' => 'gerente', 'active' => true]);
        $customer = DB::table('customers')->insertGetId(['name' => 'VIP histórico', 'phone' => '0000000099', 'points' => 42]);
        $order = DB::table('orders')->insertGetId([
            'user_id' => $actor->id, 'customer_id' => $customer, 'total' => '30.00', 'points_earned' => 3,
        ]);
        $category = DB::table('categories')->insertGetId(['name' => 'Prueba']);
        $product = DB::table('products')->insertGetId(['name' => 'Café', 'price' => '30.00', 'category_id' => $category]);
        $ingredient = DB::table('ingredients')->insertGetId(['name' => 'Insumo', 'unit' => 'g', 'current_quantity' => '50.00']);
        $line = DB::table('order_items')->insertGetId([
            'order_id' => $order, 'product_id' => $product, 'quantity' => 1,
            'unit_price' => '30.00', 'subtotal' => '30.00', 'manual_stock_units' => 0,
        ]);
        DB::table('order_item_consumptions')->insert([
            'order_item_id' => $line, 'ingredient_id' => $ingredient, 'ingredient_name' => 'Insumo', 'unit' => 'g', 'quantity' => '12.50',
        ]);

        $movementId = DB::table('vip_point_movements')->insertGetId([
            'customer_id' => $customer, 'order_id' => $order, 'user_id' => $actor->id,
            'type' => 'acumulacion', 'points' => 3, 'reason' => 'Venta de prueba anterior',
            'created_at' => now()->subDay(),
        ]);
        $oldPoints = (array) DB::table('vip_point_movements')->find($movementId);
        $oldConsumption = DB::table('order_item_consumptions')->first();

        DB::table('customers')->where('id', $customer)->update(['points' => 42.5]);
        try {
            Artisan::call('migrate', ['--path' => [$stage31[1]], '--force' => true]);
            $this->fail('Un saldo fraccionario no debe convertirse en un saldo de apertura.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('saldos VIP fraccionarios', $exception->getMessage());
        }
        $this->assertFalse(Schema::hasColumn('customers', 'points_opening_balance'));
        $this->assertSame(42.5, DB::table('customers')->where('id', $customer)->value('points'));
        DB::table('customers')->where('id', $customer)->update(['points' => 42]);

        $this->assertSame(0, Artisan::call('migrate', ['--path' => $stage31, '--force' => true]), Artisan::output());
        $this->assertSame(33, DB::table('migrations')->count());
        $newPoints = (array) DB::table('vip_point_movements')->find($movementId);
        $this->assertSame($oldPoints, array_intersect_key($newPoints, $oldPoints));
        $this->assertNull($newPoints['balance_before']);
        $this->assertNull($newPoints['balance_after']);
        $this->assertDatabaseHas('customers', ['id' => $customer, 'points' => 42, 'points_opening_balance' => 42]);
        $this->assertDatabaseCount('order_inventory_manifests', 0);
        $this->assertEquals($oldConsumption, DB::table('order_item_consumptions')->first());
        $this->assertSame([], DB::select('PRAGMA foreign_key_check'));
        $this->assertStringContainsString('WHERE order_state_change_id IS NULL',
            DB::table('sqlite_master')->where('name', 'vip_point_movements_sale_type_unique')->value('sql'));

        $this->assertSame(0, Artisan::call('migrate:rollback', ['--step' => 2, '--force' => true]), Artisan::output());
        $this->assertSame(31, DB::table('migrations')->count());
        $this->assertFalse(Schema::hasTable('order_inventory_manifests'));
        $this->assertFalse(Schema::hasColumn('customers', 'points_opening_balance'));
        $this->assertSame($oldPoints, (array) DB::table('vip_point_movements')->find($movementId));
        $this->assertSame([], DB::select('PRAGMA foreign_key_check'));

        $this->assertSame(0, Artisan::call('migrate', ['--path' => $stage31, '--force' => true]), Artisan::output());
        $this->assertSame(33, DB::table('migrations')->count());
        $this->assertSame([], DB::select('PRAGMA foreign_key_check'));
        $this->assertSame('ok', DB::selectOne('PRAGMA quick_check')->quick_check);

        DB::table('order_inventory_manifests')->insert(['order_id' => $order, 'snapshot' => '{}']);
        try {
            Artisan::call('migrate:rollback', ['--step' => 2, '--force' => true]);
            $this->fail('Una reversión conjunta eliminaría un manifiesto.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('eliminaría manifiestos de ventas', $exception->getMessage());
        }
        $this->assertSame(33, DB::table('migrations')->count());
        DB::table('order_inventory_manifests')->where('order_id', $order)->delete();

        // El panel actual requiere la comprobación secuencial de la Etapa 3.2.
        Artisan::call('migrate', ['--path' => ['database/migrations/2026_11_27_060000_verify_vip_point_sequences.php'], '--force' => true]);
        $this->actingAs($actor)->putJson(route('vip.customer.update', $customer), [
            'name' => 'VIP histórico', 'phone' => '0000000099', 'active' => '1',
            'points_before' => 42, 'points_version' => 0, 'points' => 48, 'points_reason' => 'Ajuste de prueba posterior',
        ])->assertRedirectToRoute('vip.index');
        $entry = Customer::findOrFail($customer);
        $this->assertSame(48, $entry->points_opening_balance + $entry->pointMovements()->whereNotNull('balance_after')->sum('points'));
        $this->assertDatabaseHas('vip_point_movements', ['type' => 'ajuste_manual', 'customer_id' => $customer, 'order_id' => null, 'balance_before' => 42, 'balance_after' => 48]);
        $this->assertSame([], DB::select('PRAGMA foreign_key_check'));

        try {
            $migration = require base_path($stage31[1]);
            $migration->down();
            $this->fail('Una reversión eliminaría el movimiento nuevo.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('eliminaría auditoría VIP', $exception->getMessage());
        }

        $this->assertSame(34, DB::table('migrations')->count());
        $this->assertDatabaseCount('vip_point_movements', 2);
    }
}

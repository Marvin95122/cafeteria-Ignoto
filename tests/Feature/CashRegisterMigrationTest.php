<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CashRegisterMigrationTest extends TestCase
{
    public function test_stage_two_upgrade_links_only_unique_candidates_and_is_reversible_on_fixture(): void
    {
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->freezeTime(function () {
            $paths = array_map(fn ($path) => 'database/migrations/'.basename($path),
                glob(database_path('migrations/*.php')));
            $basePaths = array_values(array_filter($paths, fn ($path) =>
                strcmp(basename($path), '2026_11_27_000000_create_order_item_consumptions.php') <= 0));
            $stageThreePaths = array_values(array_filter($paths, fn ($path) =>
                preg_match('/2026_11_27_0[123]0000_/', $path) === 1));
            $this->assertCount(28, $basePaths);
            $this->assertSame(0, Artisan::call('migrate', ['--path' => $basePaths, '--force' => true]), Artisan::output());

            $user = User::factory()->create(['role' => 'admin', 'active' => true]);
            $first = $this->register($user->id, '2026-01-01 08:00:00', '2026-01-01 10:00:00');
            $this->register($user->id, '2026-01-01 10:00:00', '2026-01-01 11:00:00');
            $open = $this->register($user->id, '2026-01-01 12:00:00', null);
            $this->register($user->id, '2026-01-01 13:00:00', null);
            $moments = ['2026-01-01 09:00:00', '2026-01-01 10:00:00', '2026-01-01 11:30:00', '2026-01-01 12:30:00', '2026-01-01 14:00:00'];
            $ids = [];
            foreach ($moments as $moment) {
                $ids[] = DB::table('orders')->insertGetId(['user_id' => $user->id, 'total' => '8.15', 'created_at' => $moment]);
            }
            $category = DB::table('categories')->insertGetId(['name' => 'Prueba']);
            $product = DB::table('products')->insertGetId(['name' => 'Producto ficticio', 'category_id' => $category, 'price' => '8.15']);
            $ingredient = DB::table('ingredients')->insertGetId(['name' => 'Café ficticio', 'unit' => 'g']);
            $line = DB::table('order_items')->insertGetId([
                'order_id' => $ids[0], 'product_id' => $product, 'quantity' => 1, 'unit_price' => '8.15',
                'subtotal' => '8.15', 'manual_stock_units' => 0, 'product_name' => 'Producto ficticio',
            ]);
            DB::table('order_item_consumptions')->insert(['order_item_id' => $line, 'ingredient_id' => $ingredient, 'ingredient_name' => 'Café ficticio', 'unit' => 'g', 'quantity' => 10]);
            $original = DB::table('order_item_consumptions')->first();

            $this->assertSame(0, Artisan::call('migrate', ['--path' => $stageThreePaths, '--force' => true]), Artisan::output());
            $expected = [$first, null, null, $open, null];
            $this->assertSame($expected, DB::table('orders')->orderBy('id')->pluck('cash_register_id')->all());
            $snapshot = json_decode(DB::table('cash_registers')->find($first)->closing_snapshot, true);
            $this->assertSame('registro_previo', $snapshot['source']);
            $this->assertSame(14.25, $snapshot['actual_amount']);
            $this->assertEquals($original, DB::table('order_item_consumptions')->first());
            $this->assertSame([], DB::select('PRAGMA foreign_key_check'));

            $this->assertSame(0, Artisan::call('migrate:rollback', ['--path' => $stageThreePaths, '--step' => 3, '--force' => true]), Artisan::output());
            $this->assertSame(28, DB::table('migrations')->count());
            $this->assertDatabaseCount('orders', 5);
            $this->assertEquals($original, DB::table('order_item_consumptions')->first());

            $this->assertSame(0, Artisan::call('migrate', ['--path' => $stageThreePaths, '--force' => true]), Artisan::output());
            $this->assertSame(31, DB::table('migrations')->count());
            $this->assertSame($expected, DB::table('orders')->orderBy('id')->pluck('cash_register_id')->all());
            $this->assertSame('ok', DB::selectOne('PRAGMA quick_check')->quick_check);
            $this->assertSame([], DB::select('PRAGMA foreign_key_check'));

            $directory = getenv('IGNOTO_STAGE3_EVIDENCE_DIR');
            if ($directory && is_dir($directory)) {
                file_put_contents($directory.'/migracion-historica.json', json_encode([
                    'historical_orders' => 5, 'uniquely_linked' => 2, 'unassigned' => 3,
                    'ambiguous' => 2, 'no_candidate' => 1,
                    'historic_consumption_preserved' => true, 'from_migrations' => 28, 'to_migrations' => 31,
                    'rollback_and_reapply' => true, 'quick_check' => 'ok', 'foreign_key_check' => [],
                ], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR).PHP_EOL);
            }
        });
    }

    private function register(int $user, string $opens, ?string $closes): int
    {
        return DB::table('cash_registers')->insertGetId([
            'user_id' => $user, 'status' => $closes === null ? 'abierta' : 'cerrada',
            'opened_at' => $opens, 'closed_at' => $closes, 'actual_amount' => $closes === null ? null : 14.25,
        ]);
    }
}

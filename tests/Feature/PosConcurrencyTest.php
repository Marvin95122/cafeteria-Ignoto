<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use PDO;
use Symfony\Component\Process\Process;
use Tests\Support\CreatesSaleFixtures;
use Tests\TestCase;

class PosConcurrencyTest extends TestCase
{
    use CreatesSaleFixtures;

    private string $directory;
    private User $secondEmployee;

    protected function setUp(): void
    {
        parent::setUp();

        $this->directory = sys_get_temp_dir().DIRECTORY_SEPARATOR.'ignoto-checkout-'.bin2hex(random_bytes(8));
        $this->assertTrue(mkdir($this->directory, 0700));
        $file = $this->directory.'/fixture.sqlite';
        touch($file);
        config(['database.connections.sqlite.database' => $file]);
        DB::purge('sqlite');

        $this->assertSame(0, Artisan::call('migrate', ['--force' => true]), Artisan::output());
        $this->createSaleFixtures();
        $this->secondEmployee = User::factory()->create(['role' => 'empleado', 'active' => true]);
    }

    protected function tearDown(): void
    {
        DB::purge('sqlite');
        File::deleteDirectory($this->directory);

        parent::tearDown();
    }

    public function test_two_simultaneous_charges_cannot_sell_the_last_manual_unit(): void
    {
        $product = $this->manualProduct(1);
        [$winner, $loser] = $this->race(['items' => [$this->line($product)]]);
        $this->assertStringContainsString('Inventario insuficiente', $loser['body']['message']);
        $this->assertSame(0, $product->fresh()->stock);
        $this->assertDatabaseHas('orders', ['user_id' => $winner['actor'], 'total' => '8.15']);
        $this->assertDatabaseCount('order_items', 1);
        $this->assertDatabaseCount('order_item_consumptions', 0);
        $this->assertDatabaseCount('inventory_movements', 0);

        $this->record('última unidad manual', [$winner, $loser], ['stock' => $product->fresh()->stock]);
    }

    public function test_two_products_cannot_sell_the_same_last_ingredient_concurrently(): void
    {
        $coffee = $this->ingredient('Café', '18.25');
        $latte = $this->recipeProduct('Latte', [$coffee->id => '18.25']);
        $cortado = $this->recipeProduct('Cortado', [$coffee->id => '18.25']);
        [$winner, $loser] = $this->race(['items' => [$this->line($latte)]], ['items' => [$this->line($cortado)]]);
        $this->assertStringContainsString('Inventario insuficiente de Café', $loser['body']['message']);
        $this->assertSame(0, $coffee->fresh()->current_quantity);
        $this->assertDatabaseCount('order_item_consumptions', 1);
        $this->assertDatabaseCount('inventory_movements', 1);
        $this->assertDatabaseHas('inventory_movements', ['ingredient_id' => $coffee->id, 'quantity' => '18.25']);

        $this->record('última cantidad de ingrediente compartido', [$winner, $loser], [
            'current_quantity' => $coffee->fresh()->current_quantity,
        ]);
    }

    public function test_concurrent_redemptions_do_not_spend_same_points_twice(): void
    {
        $product = $this->manualProduct(2, '10.00');
        $customer = $this->customer(10);
        [$winner, $loser] = $this->race([
            'payment_method' => 'puntos', 'customer_id' => $customer->id, 'items' => [$this->line($product)],
        ]);

        $this->assertStringContainsString('Saldo de puntos insuficiente', $loser['body']['message']);
        $this->assertSame(0, $customer->fresh()->points);
        $this->assertSame(1, $product->fresh()->stock);
        $this->assertDatabaseHas('orders', ['user_id' => $winner['actor'], 'points_used' => 10]);

        $this->record('último saldo VIP', [$winner, $loser], [
            'points' => $customer->fresh()->points, 'stock' => $product->fresh()->stock,
        ]);
    }

    public function test_busy_commit_exhausts_retries_and_rolls_back(): void
    {
        $product = $this->manualProduct(1, '10.00');
        $customer = $this->customer(10);
        $reader = new PDO('sqlite:'.$this->directory.'/fixture.sqlite');
        $reader->beginTransaction();
        $reader->query('SELECT stock FROM products')->fetchAll();
        $worker = $this->worker($this->employee->id, [
            'payment_method' => 'puntos', 'customer_id' => $customer->id, 'items' => [$this->line($product)],
        ]);

        try {
            $worker->start();
            $result = $this->readWorkerResponse($worker);
        } finally {
            $worker->stop();
            $reader->rollBack();
        }

        $this->assertSame(409, $result['status']);
        $this->assertSame(['attempt', 'began', 'rolled_back', 'attempt', 'began', 'rolled_back', 'attempt', 'began', 'rolled_back'],
            array_column($result['trace'], 'phase'));
        $this->assertStringContainsString('Intenta de nuevo', $result['body']['message']);
        $this->assertSame(1, $product->fresh()->stock);
        $this->assertSame(10, $customer->fresh()->points);
        $this->assertNoSale();

        $this->record('COMMIT bloqueado agota reintentos', [$result], ['points' => $customer->fresh()->points, 'stock' => $product->fresh()->stock]);
    }

    private function race(array $left, ?array $right = null): array
    {
        $first = $this->worker($this->employee->id, $left, $this->secondEmployee->id);
        $second = $this->worker($this->secondEmployee->id, $right ?? $left, $this->employee->id);

        try {
            $first->start();
            $second->start();

            $deadline = hrtime(true) + 4_000_000_000;
            while (! is_file($this->directory.'/ready-'.$this->employee->id)
                || ! is_file($this->directory.'/ready-'.$this->secondEmployee->id)) {
                if (hrtime(true) >= $deadline || ! $first->isRunning() || ! $second->isRunning()) {
                    $this->fail('No llegaron ambos cobros a la barrera. '.$first->getOutput().$second->getOutput().$first->getErrorOutput().$second->getErrorOutput());
                }
                usleep(5_000);
                clearstatcache();
            }

            touch($this->directory.'/start');
            $a = $this->readWorkerResponse($first);
            $b = $this->readWorkerResponse($second);
        } finally {
            $first->stop();
            $second->stop();
        }

        $this->assertNotSame($a['pid'], $b['pid']);
        $this->assertNotSame($a['actor'], $b['actor']);
        [$winner, $loser] = $a['status'] === 200 ? [$a, $b] : [$b, $a];

        $this->assertSame(200, $winner['status'], json_encode([$a, $b]));
        $this->assertSame(422, $loser['status'], json_encode([$a, $b]));
        $this->assertSame($winner['actor'], (int) file_get_contents($this->directory.'/holder'));
        $this->assertSame(['attempt', 'began', 'committed'], array_column($winner['trace'], 'phase'));
        $this->assertSame(['attempt', 'attempt', 'began', 'rolled_back'], array_column($loser['trace'], 'phase'));
        $this->assertLessThan($winner['trace'][2]['ns'], $loser['trace'][1]['ns'], 'El segundo proceso reintentó durante la primera transacción.');
        $this->assertDatabaseCount('orders', 1);

        return [$winner, $loser];
    }

    private function worker(int $actor, array $data, int $rival = 0): Process
    {
        return new Process(
            [PHP_BINARY, base_path('tests/Support/pos-checkout-worker.php'), $this->directory, (string) $actor, (string) $rival],
            base_path(),
            null,
            json_encode($data + ['payment_method' => 'tarjeta'], JSON_THROW_ON_ERROR),
            12
        );
    }

    private function readWorkerResponse(Process $process): array
    {
        $this->assertSame(0, $process->wait(), $process->getErrorOutput());
        $result = json_decode($process->getOutput(), true);
        $this->assertIsArray($result, $process->getOutput());
        $this->assertSame(0, $result['transaction_level']);
        $this->assertFalse($result['pdo_in_transaction']);

        return $result;
    }

    private function record(string $scenario, array $requests, array $balances): void
    {
        $directory = getenv('IGNOTO_TEST_EVIDENCE_DIR');
        if ($directory && is_dir($directory)) {
            file_put_contents($directory.'/concurrencia.jsonl', json_encode([
                'scenario' => $scenario,
                'requests' => $requests,
                'balances' => $balances,
                'orders' => DB::table('orders')->count(),
                'lines' => DB::table('order_items')->count(),
                'movements' => DB::table('inventory_movements')->count(),
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE).PHP_EOL, FILE_APPEND | LOCK_EX);
        }
    }
}

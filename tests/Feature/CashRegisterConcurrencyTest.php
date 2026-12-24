<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\Order;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Process\Process;
use Tests\Support\CreatesSaleFixtures;
use Tests\TestCase;

class CashRegisterConcurrencyTest extends TestCase
{
    use CreatesSaleFixtures;

    private CashRegister $register;
    private User $admin;
    private User $secondAdmin;
    private string $password;
    private string $directory;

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
        $this->register = CashRegister::sole();
        $this->register->update(['opening_amount' => '100.25']);
        $this->password = bin2hex(random_bytes(16));
        $this->admin = User::factory()->create(['role' => 'admin', 'password' => $this->password, 'active' => true]);
        $this->secondAdmin = User::factory()->create(['role' => 'admin', 'password' => $this->password, 'active' => true]);
        $this->actingAs($this->admin);
    }

    protected function tearDown(): void
    {
        DB::purge('sqlite');
        File::deleteDirectory($this->directory);
        parent::tearDown();
    }

    #[DataProvider('writeOrder')]
    public function test_a_real_checkout_and_register_close_share_the_same_lock(bool $saleFirst): void
    {
        $product = $this->manualProduct(1);
        $sale = [$this->employee, 'POST', '/pos', [
            'cash_register_id' => $this->register->id, 'items' => [$this->line($product)], 'payment_method' => 'efectivo', 'cash_received' => 10,
        ]];
        $close = [$this->admin, 'POST', '/caja/cerrar', [
            'cash_register_id' => $this->register->id, 'actual_amount' => $saleFirst ? '108.40' : '100.25',
        ]];
        $requests = $saleFirst ? $this->race($sale, $close) : $this->race($close, $sale);
        $this->assertSame([200, $saleFirst ? 200 : 422], array_column($requests, 'status'));
        $this->assertSame('cerrada', $this->register->fresh()->status);
        $this->assertSame($saleFirst ? '108.40' : '100.25', $this->register->fresh()->closing_snapshot['expected_amount']);
        $this->assertSame($saleFirst ? 0 : 1, $product->fresh()->stock);
        $this->assertDatabaseCount('orders', $saleFirst ? 1 : 0);
        if ($saleFirst) {
            $this->assertSame($this->register->id, Order::sole()->cash_register_id);
        }
        $this->record($saleFirst ? 'venta antes del cierre' : 'cierre antes de la venta', $requests,
            ['expected_at_close' => $this->register->fresh()->closing_snapshot['expected_amount'], 'stock' => $product->fresh()->stock]);
    }

    public static function writeOrder(): array
    {
        return ['venta gana' => [true], 'cierre gana' => [false]];
    }

    public function test_the_two_cancellation_routes_cannot_duplicate_the_return_or_vip_refund(): void
    {
        $product = $this->manualProduct(1, '8.00');
        $customer = $this->customer(8);
        $order = $this->sale($this->line($product), $customer->id);
        $data = $this->cancelData();
        $requests = $this->race(
            [$this->admin, 'POST', "/caja/venta/{$order->id}/cancelar", $data],
            [$this->secondAdmin, 'POST', "/caja/{$this->register->id}/venta/{$order->id}/cancelar", $data],
        );

        $this->assertSame([200, 422], array_column($requests, 'status'));
        $this->assertDatabaseCount('order_state_changes', 1);
        $this->assertDatabaseCount('vip_point_movements', 2);
        $this->assertSame(8, $customer->fresh()->points);
        $this->assertSame(1, $product->fresh()->stock);
        $this->record('dos rutas de cancelación del mismo ticket', $requests, ['points' => $customer->fresh()->points, 'stock' => $product->fresh()->stock]);
    }

    public function test_two_restorations_for_one_customer_cannot_spend_the_same_points(): void
    {
        $product = $this->manualProduct(6, '8.00');
        $customer = $this->customer(16);
        $first = $this->sale($this->line($product), $customer->id);
        $second = $this->sale($this->line($product), $customer->id);
        foreach ([$first, $second] as $order) {
            $this->postJson(route('cash_registers.cancel_order', $order), $this->cancelData())->assertOk();
        }
        $this->sale($this->line($product), $customer->id);
        $data = ['admin_password' => $this->password, 'version' => 1, 'restore_reason' => 'Restauración simultánea'];
        $prefix = "/caja/{$this->register->id}/venta";
        $requests = $this->race(
            [$this->admin, 'PATCH', "$prefix/{$first->id}/habilitar", $data],
            [$this->secondAdmin, 'PATCH', "$prefix/{$second->id}/habilitar", $data],
        );

        $this->assertSame([200, 422], array_column($requests, 'status'));
        $this->assertDatabaseHas('orders', ['id' => $first->id, 'status' => 'completado']);
        $this->assertDatabaseHas('orders', ['id' => $second->id, 'status' => 'cancelado']);
        $this->assertDatabaseCount('vip_point_movements', 6);
        $this->assertDatabaseCount('order_state_changes', 3);
        $this->assertSame(0, $customer->fresh()->points);
        $this->assertSame(4, $product->fresh()->stock);
        $this->record('reactivaciones de órdenes distintas con el mismo saldo VIP', $requests,
            ['points' => $customer->fresh()->points, 'stock' => $product->fresh()->stock]);
    }

    public function test_a_stale_concurrent_cancellation_cannot_cancel_a_just_restored_ticket(): void
    {
        $product = $this->manualProduct(1, '8.00');
        $customer = $this->customer(8);
        $order = $this->sale($this->line($product), $customer->id);
        $this->postJson(route('cash_registers.cancel_order', $order), $this->cancelData())->assertOk();

        $requests = $this->race(
            [$this->admin, 'PATCH', "/caja/{$this->register->id}/venta/{$order->id}/habilitar", [
                'admin_password' => $this->password, 'version' => 1, 'restore_reason' => 'Habilitación confirmada',
            ]],
            [$this->secondAdmin, 'POST', "/caja/venta/{$order->id}/cancelar", $this->cancelData()],
        );

        $this->assertSame([200, 422], array_column($requests, 'status'));
        $this->assertDatabaseHas('orders', ['id' => $order->id, 'status' => 'completado', 'lifecycle_version' => 2]);
        $this->assertSame(0, $customer->fresh()->points);
        $this->assertSame(0, $product->fresh()->stock);
        $this->assertDatabaseCount('order_state_changes', 2);
        $this->record('reactivación contra cancelación repetida', $requests, ['status' => $order->fresh()->status, 'version' => 2]);
    }

    public function test_a_second_concurrent_close_cannot_replace_the_original_count(): void
    {
        $requests = $this->race(
            [$this->admin, 'POST', '/caja/cerrar', [
                'cash_register_id' => $this->register->id, 'actual_amount' => '100.25', 'notes' => 'Primer conteo',
            ]],
            [$this->secondAdmin, 'POST', '/caja/cerrar', [
                'cash_register_id' => $this->register->id, 'actual_amount' => '99.20', 'notes' => 'Segundo conteo',
            ]],
        );

        $this->assertSame([200, 422], array_column($requests, 'status'));
        $snapshot = $this->register->fresh()->closing_snapshot;
        $this->assertSame('100.25', $snapshot['actual_amount']);
        $this->assertSame('Primer conteo', $snapshot['notes']);
        $this->assertSame($this->admin->id, $snapshot['closed_by']);
        $this->record('dos cierres del mismo turno', $requests, ['actual_amount' => $snapshot['actual_amount'], 'stored_count' => 1]);
    }

    public function test_concurrent_vip_adjustments_from_one_version_post_only_one_movement(): void
    {
        $customer = $this->customer(5);
        $uri = "/vip-management/customer/{$customer->id}";
        $form = [
            'name' => $customer->name, 'phone' => $customer->phone, 'points_before' => 5,
            'points_version' => 0, 'points_reason' => 'Ajuste concurrente ficticio', 'active' => '1',
        ];

        $responses = $this->race(
            [$this->admin, 'PUT', $uri, $form + ['points' => 12]],
            [$this->secondAdmin, 'PUT', $uri, $form + ['points' => 2]],
        );

        $this->assertSame([302, 422], array_column($responses, 'status'));
        $this->assertSame(12, $customer->fresh()->points);
        $this->assertSame(1, $customer->fresh()->points_version);
        $movement = $customer->pointMovements()->sole();
        $this->assertSame([$this->admin->id, 7, 5, 12], [$movement->user_id, $movement->points, $movement->balance_before, $movement->balance_after]);
        $this->record('ajustes VIP simultáneos sobre la misma versión', $responses, ['points' => 12, 'version' => 1]);
    }

    #[DataProvider('writeOrder')]
    public function test_shift_lock_serializes_movement_and_close(bool $movementFirst): void
    {
        $deposit = [$this->admin, 'POST', '/caja/movimientos', [
            'cash_register_id' => $this->register->id, 'admin_password' => $this->password,
            'type' => 'ingreso', 'method' => 'efectivo', 'amount' => '9.99',
            'concept' => 'Fondo extra', 'reason' => 'Prueba de cierre',
            'request_key' => (string) \Illuminate\Support\Str::uuid(),
        ]];
        $amount = $movementFirst ? '110.24' : '100.25';
        $close = [$this->secondAdmin, 'POST', '/caja/cerrar', [
            'cash_register_id' => $this->register->id, 'actual_amount' => $amount,
        ]];
        $responses = $movementFirst ? $this->race($deposit, $close) : $this->race($close, $deposit);
        $this->assertSame([200, $movementFirst ? 200 : 422], array_column($responses, 'status'));
        $this->assertDatabaseCount('cash_movements', $movementFirst ? 1 : 0);
        $this->assertSame($amount, $this->register->fresh()->closing_snapshot['expected_amount']);
    }

    public function test_two_transfers_cannot_spend_the_same_cash_or_repeat_a_request(): void
    {
        $data = [
            'cash_register_id' => $this->register->id, 'admin_password' => $this->password,
            'type' => 'traspaso', 'method' => 'efectivo', 'amount' => '80.25',
            'concept' => 'Control interno', 'reason' => 'Prueba de concurrencia',
            'request_key' => (string) \Illuminate\Support\Str::uuid(),
        ];
        $responses = $this->race(
            [$this->admin, 'POST', '/caja/movimientos', $data],
            [$this->secondAdmin, 'POST', '/caja/movimientos', array_replace($data, ['request_key' => (string) \Illuminate\Support\Str::uuid()])],
        );
        $this->assertSame([200, 422], array_column($responses, 'status'));
        $this->assertDatabaseCount('cash_movements', 1);
        $stats = \App\Services\CashRegisterTotals::for($this->register->fresh());
        $this->assertSame('20.00', $stats['expected_cash']);
        $this->assertSame(8025, $stats['card_balance_cents']);
        $this->postJson('/caja/movimientos', $data)->assertJsonValidationErrors('request_key');
        $this->record('traspasos que compiten por el efectivo', $responses, ['efectivo' => '20.00', 'tarjeta' => '80.25']);
    }

    public function test_simultaneous_cash_cancellations_create_only_one_expense(): void
    {
        $order = $this->monetarySale('efectivo');
        [$uri, $data] = $this->cashCancellation($order);
        $responses = $this->race([$this->admin, 'POST', $uri, $data], [$this->secondAdmin, 'POST', $uri, $data]);
        $this->assertSame([200, 422], array_column($responses, 'status'));
        $this->assertDatabaseCount('order_state_changes', 1);
        $this->assertDatabaseCount('order_refund_resolutions', 1);
        $this->assertDatabaseCount('expenses', 1);
        $this->assertDatabaseHas('cash_registers', ['id' => $this->register->id, 'expected_amount' => '100.25']);
        $this->record('cancelaciones simultáneas de un ticket en efectivo', $responses, ['gastos' => 1, 'esperado' => '100.25']);
    }

    public function test_simultaneous_card_cancellations_cannot_register_two_outcomes_for_one_ticket(): void
    {
        $order = $this->monetarySale('tarjeta');
        $uri = "/caja/venta/{$order->id}/cancelar";
        $data = $this->cancelData();
        $responses = $this->race(
            [$this->admin, 'POST', $uri, array_replace($data, ['action_type' => 'merma'])],
            [$this->secondAdmin, 'POST', $uri, $data],
        );
        $this->assertSame([200, 422], array_column($responses, 'status'));
        $this->assertSame('cancelado', $order->fresh()->status);
        $this->assertSame('merma', $order->stateChanges()->sole()->inventory_action);
        $this->assertSame(5, $order->items()->sole()->product->stock);
        $this->assertDatabaseCount('order_refund_resolutions', 1);
        $this->assertDatabaseCount('expenses', 0);
        $this->record('cancelaciones simultáneas de un ticket de tarjeta', $responses, ['registros' => 1, 'gastos' => 0, 'inventario' => 'merma']);
    }

    #[DataProvider('refundOrder')]
    public function test_cash_cancellation_and_close_share_the_shift_lock(bool $confirmFirst): void
    {
        $order = $this->monetarySale('efectivo');
        [$uri, $data] = $this->cashCancellation($order);
        $cancel = [$this->admin, 'POST', $uri, $data];
        $close = [$this->secondAdmin, 'POST', '/caja/cerrar', [
            'cash_register_id' => $this->register->id, 'actual_amount' => $confirmFirst ? '100.25' : '108.40',
        ]];
        $responses = $confirmFirst ? $this->race($cancel, $close) : $this->race($close, $cancel);
        $this->assertSame([200, $confirmFirst ? 200 : 422], array_column($responses, 'status'));
        $this->assertDatabaseCount('expenses', $confirmFirst ? 1 : 0);
        $this->assertSame($confirmFirst ? 'cancelado' : 'completado', $order->fresh()->status);
        $expected = $this->register->fresh()->closing_snapshot['expected_amount'];
        $this->assertSame($confirmFirst ? '100.25' : '108.40', $expected);
        $this->record($confirmFirst ? 'cancelación antes del cierre' : 'cierre antes de la cancelación', $responses,
            ['esperado_cierre' => $expected, 'estado_ticket' => $order->fresh()->status]);
    }

    public static function refundOrder(): array
    {
        return ['cancelación primero' => [true], 'cierre primero' => [false]];
    }

    private function monetarySale(string $method): Order
    {
        $id = $this->postJson(route('pos.store'), [
            'items' => [$this->line($this->manualProduct())], 'payment_method' => $method,
            'cash_received' => $method === 'efectivo' ? '10.00' : null,
        ])->assertOk()->json('order_id');

        return Order::findOrFail($id);
    }

    private function cashCancellation(Order $order): array
    {
        return ["/caja/{$this->register->id}/venta/{$order->id}/cancelar", $this->cancelData() + [
            'payout_register_id' => $this->register->id,
        ]];
    }

    private function sale(array $line, int $customerId): Order
    {
        $result = $this->postJson(route('pos.store'), ['items' => [$line], 'payment_method' => 'puntos', 'customer_id' => $customerId])->assertOk();

        return Order::findOrFail($result->json('order_id'));
    }

    private function cancelData(): array
    {
        return ['admin_password' => $this->password, 'version' => 0, 'cancellation_reason' => 'Cancelación simultánea', 'action_type' => 'devolver'];
    }

    private function race(array $first, array $second): array
    {
        $a = $this->worker($first, $second[0]->id);
        $b = $this->worker($second, $first[0]->id, 'wait-for-writer');

        try {
            $a->start();
            $b->start();
            $deadline = hrtime(true) + 4_000_000_000;
            while (! is_file($this->directory.'/ready-'.$first[0]->id) || ! is_file($this->directory.'/ready-'.$second[0]->id)) {
                if (hrtime(true) >= $deadline || ! $a->isRunning() || ! $b->isRunning()) {
                    $this->fail('No llegaron las dos solicitudes al bloqueo. '.$a->getOutput().$b->getOutput());
                }

                usleep(5_000);
                clearstatcache();
            }

            touch($this->directory.'/start');
            [$winner, $other] = [$this->readResponse($a), $this->readResponse($b)];
        } finally {
            $a->stop();
            $b->stop();
        }

        $this->assertNotSame($winner['pid'], $other['pid']);
        $this->assertSame($first[0]->id, (int) file_get_contents($this->directory.'/holder'));
        $this->assertSame(['attempt', 'began', 'committed'], array_column($winner['trace'], 'phase'));
        $this->assertSame(['attempt', 'attempt', 'began', $other['status'] === 200 ? 'committed' : 'rolled_back'],
            array_column($other['trace'], 'phase'));
        $this->assertLessThan($winner['trace'][2]['ns'], $other['trace'][1]['ns']);

        return [$winner, $other];
    }

    private function worker(array $request, int $rivalId, string $priority = ''): Process
    {
        [$actor, $method, $path, $payload] = $request;

        return new Process(
            [PHP_BINARY, base_path('tests/Support/pos-checkout-worker.php'), $this->directory, (string) $actor->id, (string) $rivalId, $method, $path, $priority],
            base_path(), null, json_encode($payload, JSON_THROW_ON_ERROR), 12
        );
    }

    private function readResponse(Process $worker): array
    {
        $this->assertSame(0, $worker->wait(), $worker->getErrorOutput());
        $response = json_decode($worker->getOutput(), true);
        $this->assertIsArray($response, $worker->getOutput());
        $this->assertSame(0, $response['transaction_level']);
        $this->assertFalse($response['pdo_in_transaction']);

        return $response;
    }

    private function record(string $name, array $requests, array $result): void
    {
        $directory = getenv('IGNOTO_STAGE3_EVIDENCE_DIR');
        if ($directory && is_dir($directory)) {
            file_put_contents($directory.'/concurrencia-etapa-3.jsonl', json_encode([
                'scenario' => $name, 'requests' => $requests, 'result' => $result,
                'orders' => DB::table('orders')->count(),
                'audit_entries' => DB::table('order_state_changes')->count(),
                'point_movements' => DB::table('vip_point_movements')->count(),
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE).PHP_EOL, FILE_APPEND | LOCK_EX);
        }
    }
}

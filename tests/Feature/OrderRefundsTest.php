<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\Expense;
use App\Models\InventoryMovement;
use App\Models\Order;
use App\Models\User;
use App\Services\CashRegisterTotals;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\CreatesSaleFixtures;
use Tests\TestCase;

class OrderRefundsTest extends TestCase
{
    use CreatesSaleFixtures, RefreshDatabase;

    private CashRegister $register;
    private User $admin;
    private string $password;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createSaleFixtures();
        $this->register = CashRegister::sole();
        $this->register->update(['opening_amount' => '100.00']);
        $this->password = bin2hex(random_bytes(24));
        $this->admin = User::factory()->create(['role' => 'admin', 'active' => true, 'password' => $this->password]);
        $this->actingAs($this->admin);
    }

    public function test_cash_cancellation_returns_stock_and_records_the_original_amount_once(): void
    {
        $order = $this->sell('efectivo');
        $body = ['payout_register_id' => $this->register->id, 'amount' => '1.00'];
        $this->cancel($order, $body)->assertOk();
        $this->cancel($order, $body)->assertUnprocessable();
        $this->assertSame('cancelado', $order->fresh()->status);
        $this->assertSame(6, $order->items()->sole()->product->stock);
        $expense = Expense::sole();
        $this->assertDatabaseHas('order_refunds', [
            'order_id' => $order->id, 'source' => 'cancelacion', 'requested_cents' => 815, 'reason' => 'Prueba de cancelación directa',
        ]);
        $this->assertDatabaseHas('order_refund_resolutions', ['expense_id' => $expense->id, 'kind' => 'confirmado', 'confirmed_cents' => 815, 'user_id' => $this->admin->id]);
        $this->assertDatabaseHas('cash_registers', ['id' => $this->register->id, 'expected_amount' => 100]);
        $this->assertDatabaseHas('expenses', ['id' => $expense->id, 'amount' => '8.15', 'cash_register_id' => $this->register->id]);
        $this->restore($order)->assertUnprocessable()->assertJsonValidationErrors('ticket');
        $this->deleteJson(route('cash_registers.expense.destroy', $expense), [
            'version' => 0, 'cancellation_reason' => 'Cancelar gasto ficticio', 'admin_password' => $this->password,
        ])->assertUnprocessable()->assertJsonValidationErrors('gasto');
        $this->assertDatabaseCount('order_refunds', 1);
        $this->assertDatabaseCount('order_refund_resolutions', 1);
    }

    public function test_cash_waits_for_an_open_shift_and_never_changes_the_closed_origin(): void
    {
        $order = $this->sell('efectivo');
        $this->postJson(route('cash_registers.close'), ['cash_register_id' => $this->register->id, 'actual_amount' => '108.15'])->assertOk();
        $original = $this->register->fresh()->getRawOriginal();
        $body = ['payout_register_id' => $this->register->id];
        $this->cancel($order, $body)->assertUnprocessable()->assertJsonValidationErrors('caja');
        $this->assertSame('completado', $order->fresh()->status);
        $this->assertDatabaseCount('expenses', 0);
        $this->postJson(route('cash_registers.open'), ['opening_amount' => '150.00'])->assertOk();
        $new = CashRegister::onlyOpen();
        $this->cancel($order, $body)->assertUnprocessable()->assertJsonValidationErrors('caja');
        $this->cancel($order, array_replace($body, ['payout_register_id' => $new->id]))->assertOk();
        $this->assertSame($original, $this->register->fresh()->getRawOriginal());
        $this->assertDatabaseHas('cash_registers', ['id' => $new->id, 'expected_amount' => '141.85']);
        $this->assertDatabaseHas('expenses', ['cash_register_id' => $new->id, 'amount' => '8.15']);
        $this->assertSame($this->register->id, $order->fresh()->cash_register_id);
    }

    public function test_card_cancellation_needs_no_second_form_or_reference_and_preserves_cash(): void
    {
        $order = $this->sell('tarjeta');
        $second = $this->sell('tarjeta');
        $this->get(route('cash_registers.show', $this->register))
            ->assertOk()->assertSee('Devolver insumos al inventario')->assertSee('Registrar como merma')
            ->assertDontSee('name="refund_confirmed"', false)->assertDontSee('name="terminal_reference"', false);
        $this->cancel($order)->assertOk();
        $this->cancel($second)->assertOk();
        $this->cancel($order)->assertUnprocessable();
        $this->assertSame('cancelado', $order->fresh()->status);
        $this->assertSame(6, $order->items()->sole()->product->stock);
        $this->assertDatabaseHas('order_refunds', ['order_id' => $order->id, 'method' => 'tarjeta', 'requested_cents' => 815]);
        $this->assertDatabaseHas('order_refund_resolutions', ['reference' => null, 'expense_id' => null, 'confirmed_cents' => 815, 'user_id' => $this->admin->id]);
        $this->assertDatabaseCount('order_refund_resolutions', 2);
        $this->assertDatabaseCount('expenses', 0);
        $this->assertDatabaseHas('cash_registers', ['id' => $this->register->id, 'expected_amount' => '100.00']);
        $this->get(route('reports.cash', ['period' => 'today']))->assertOk()->assertViewHas('cardRefundTotal', '16.30');
        $this->restore($order)->assertUnprocessable();
        $this->get('/caja/reembolsos')->assertNotFound();
    }

    public function test_cash_with_incomplete_history_only_allows_merma(): void
    {
        $order = $this->sell('efectivo');
        $order->inventoryManifest()->delete();
        $data = ['payout_register_id' => $this->register->id];
        $this->cancel($order, $data)->assertUnprocessable()->assertJsonValidationErrors('inventario');
        $this->assertSame('completado', $order->fresh()->status);
        $this->assertDatabaseCount('order_refunds', 0);
        $this->assertDatabaseCount('expenses', 0);
        $this->cancel($order, $data + ['action_type' => 'merma'])->assertOk();
        $this->assertDatabaseHas('order_state_changes', ['order_id' => $order->id, 'inventory_action' => 'merma']);
        $this->assertDatabaseHas('expenses', ['amount' => '8.15', 'cash_register_id' => $this->register->id]);
        $this->assertSame(5, $order->items()->sole()->product->stock);
    }

    #[DataProvider('monetaryMethods')]
    public function test_cancelled_recipe_as_merma_keeps_the_original_deduction_and_records_the_payment(string $method, int $expenseCount): void
    {
        $ingredient = $this->ingredient('Café ya preparado', 100);
        $product = $this->recipeProduct('Receta de merma', [$ingredient->id => 25], '8.15');
        $id = $this->postJson(route('pos.store'), [
            'items' => [$this->line($product)], 'payment_method' => $method, 'cash_received' => $method === 'efectivo' ? '10.00' : null,
        ])->assertOk()->json('order_id');
        $order = Order::findOrFail($id);
        $before = CashRegisterTotals::for($this->register)['expected_cash'];
        $this->assertDecimalSame(75, $ingredient->fresh()->current_quantity);

        $this->cancel($order, ['action_type' => 'merma', 'payout_register_id' => $this->register->id])->assertOk();
        $this->assertDecimalSame(75, $ingredient->fresh()->current_quantity);
        $this->assertDatabaseCount('inventory_movements', 1);
        $this->assertDatabaseHas('order_state_changes', [
            'order_id' => $id, 'inventory_action' => 'merma', 'operation' => 'cancelacion', 'user_id' => $this->admin->id,
        ]);
        $this->assertDatabaseHas('order_refunds', ['order_id' => $id, 'method' => $method, 'requested_cents' => 815]);
        $this->assertDatabaseCount('expenses', $expenseCount);
        $this->assertSame($method === 'efectivo' ? '108.15' : '100.00', $before);
        $this->assertDatabaseHas('cash_registers', ['id' => $this->register->id, 'expected_amount' => '100.00']);
        $this->assertDatabaseCount('order_refund_resolutions', 1);
        $this->restore($order)->assertUnprocessable();

        $loss = 'data-loss-ticket="'.$id.'"';
        $this->get(route('inventory_movements.index', ['type' => 'merma', 'search' => 'cancelación directa']))
            ->assertOk()->assertSee($loss, false)->assertSee('Ya consumido en la venta')->assertSee($this->admin->name);
        $this->get(route('inventory_movements.index', ['type' => 'venta']))->assertOk()->assertDontSee($loss, false);
    }

    public static function monetaryMethods(): array
    {
        return ['efectivo' => ['efectivo', 1], 'tarjeta' => ['tarjeta', 0]];
    }

    public function test_legacy_confirmed_money_and_unresolved_requests_keep_their_history(): void
    {
        $order = $this->sell('efectivo');
        $order->update(['status' => 'cancelado', 'lifecycle_version' => 1]);
        $event = $order->stateChanges()->create([
            'cash_register_id' => $this->register->id, 'user_id' => $this->admin->id, 'version' => 1,
            'operation' => 'cancelacion', 'inventory_action' => 'merma', 'reason' => 'Solicitud histórica', 'refunds_separated' => true,
        ]);
        $r = $order->refunds()->create(['order_state_change_id' => $event->id, 'requested_by' => $this->admin->id,
            'requested_cents' => 815, 'method' => 'efectivo', 'reason' => 'Solicitud de prueba anterior', 'request_key' => (string) Str::uuid()]);
        $this->restore($order)->assertUnprocessable();
        $this->assertDatabaseCount('order_refund_resolutions', 0);
        $r->resolution()->create(['kind' => 'confirmado', 'user_id' => $this->admin->id, 'confirmed_cents' => 815]);
        $this->restore($order)->assertUnprocessable();
        $this->assertSame('historico', $r->fresh()->source);
        $this->assertDatabaseHas('order_refund_resolutions', ['order_refund_id' => $r->id, 'confirmed_cents' => 815]);
    }

    public function test_permissions_and_password_protect_cancellation(): void
    {
        $order = $this->sell('efectivo');
        $body = ['payout_register_id' => $this->register->id];
        $this->cancel($order, $body + ['admin_password' => bin2hex(random_bytes(12))])->assertUnprocessable()->assertJsonValidationErrors('admin_password');
        $this->actingAs($this->employee);
        $this->cancel($order, $body, false)->assertForbidden();
        $inactive = User::factory()->create(['role' => 'gerente', 'active' => false]);
        $this->actingAs($inactive);
        $this->cancel($order, $body, false)->assertForbidden();
        $this->assertDatabaseCount('order_refunds', 0);
        $manager = User::factory()->create(['role' => 'gerente', 'active' => true, 'password' => $this->password]);
        $this->actingAs($manager);
        $this->cancel($order, $body, false)->assertOk();
        $this->assertDatabaseHas('orders', ['id' => $order->id, 'cancelled_by' => $manager->id]);
        $this->assertDatabaseHas('order_refund_resolutions', ['user_id' => $manager->id]);
    }

    public function test_failure_after_writing_the_expense_rolls_back_the_entire_cancellation(): void
    {
        $order = $this->sell('efectivo');
        Exceptions::fake();
        $this->failWrite('test_failed_cash', 'UPDATE OF expected_amount', 'cash_registers', 'test_cash_write');
        try {
            $this->cancel($order, ['payout_register_id' => $this->register->id])->assertInternalServerError();
        } finally {
            DB::unprepared('DROP TRIGGER test_failed_cash'.(DB::getDriverName() === 'pgsql' ? ' ON cash_registers' : ''));
        }
        $this->assertSame('completado', $order->fresh()->status);
        $this->assertSame(5, $order->items()->sole()->product->stock);
        $this->assertDatabaseCount('expenses', 0);
        $this->assertDatabaseCount('order_state_changes', 0);
        $this->assertDatabaseCount('order_refunds', 0);
        $this->assertDatabaseCount('order_refund_resolutions', 0);
        $this->assertDatabaseCount('cash_register_adjustments', 0);
    }

    public function test_inventory_tabs_classify_an_older_sale_label_by_its_verified_reactivation(): void
    {
        $customer = $this->customer(30);
        $ingredient = $this->ingredient('Insumo para clasificar', 100);
        $product = $this->recipeProduct('Receta de prueba', [$ingredient->id => 10]);
        $id = $this->postJson(route('pos.store'), ['items' => [$this->line($product)], 'payment_method' => 'puntos', 'customer_id' => $customer->id])->assertOk()->json('order_id');
        $order = Order::findOrFail($id);
        $this->cancel($order)->assertOk();
        $this->restore($order)->assertOk();
        $record = InventoryMovement::where('type', 'reactivacion')->sole();
        // Representa el rótulo guardado por una versión anterior.
        $record->update(['type' => 'venta']);
        $this->assertSame('reactivacion', $record->fresh()->display_type);
        $this->get(route('inventory_movements.index', ['type' => 'reactivacion']))->assertOk()->assertSee('data-movement="'.$record->id.'"', false);
        $this->get(route('inventory_movements.index', ['type' => 'venta']))->assertOk()->assertDontSee('data-movement="'.$record->id.'"', false);
        $this->assertDecimalSame(90, $ingredient->fresh()->current_quantity);
        $this->assertDatabaseCount('order_refunds', 0);
    }

    private function sell(string $method): Order
    {
        $id = $this->postJson(route('pos.store'), [
            'items' => [$this->line($this->manualProduct())], 'payment_method' => $method,
            'cash_received' => $method === 'efectivo' ? '10.00' : null,
        ])->assertOk()->json('order_id');

        return Order::findOrFail($id);
    }

    private function cancel(Order $order, array $data = [], bool $fromCut = true): TestResponse
    {
        $uri = $fromCut ? route('cash_registers.cut.cancel_order', [$this->register, $order]) : route('cash_registers.cancel_order', $order);

        return $this->postJson($uri, $data + ['version' => 0, 'action_type' => 'devolver', 'admin_password' => $this->password,
            'cancellation_reason' => 'Prueba de cancelación directa']);
    }

    private function restore(Order $order): TestResponse
    {
        return $this->patchJson(route('cash_registers.cut.restore_order', [$this->register, $order]), [
            'version' => 1, 'restore_reason' => 'Reactivación de prueba', 'admin_password' => $this->password,
        ]);
    }
}

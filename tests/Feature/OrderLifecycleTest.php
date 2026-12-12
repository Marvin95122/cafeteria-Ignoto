<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\Customer;
use App\Models\Order;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Testing\TestResponse;
use Tests\Support\CreatesSaleFixtures;
use Tests\TestCase;

class OrderLifecycleTest extends TestCase
{
    use CreatesSaleFixtures, RefreshDatabase;

    private CashRegister $register;
    private User $admin;
    private string $confirmation;
    private ?Customer $reactivationCustomer = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createSaleFixtures();
        $this->register = CashRegister::sole();
        $this->confirmation = bin2hex(random_bytes(24));
        $this->admin = User::factory()->create(['role' => 'admin', 'active' => true, 'password' => $this->confirmation]);
        $this->actingAs($this->admin);
    }

    public function test_both_paths_restore_exact_historical_recipe_extras_and_manual_units(): void
    {
        $milk = $this->ingredient('Leche', 200, 'ml');
        $coffee = $this->ingredient('Café', 60);
        $cocoa = $this->ingredient('Cacao', 20);
        $latte = $this->recipeProduct('Latte original', [$milk->id => 50]);
        $cortado = $this->recipeProduct('Cortado', [$milk->id => 25, $coffee->id => 10]);
        $water = $this->manualProduct();
        $milkExtra = $this->extra($latte, [$milk->id => 25]);
        $cocoaExtra = $this->extra($latte, [$cocoa->id => '2.25']);
        $order = $this->sell([
            $this->line($latte, 2, [['id' => $milkExtra->id], ['id' => $cocoaExtra->id]]),
            $this->line($cortado),
            $this->line($water, 2),
            $this->line($water),
        ]);
        $this->assertDecimalSame(25, $milk->fresh()->current_quantity);
        $this->assertDecimalSame(50, $coffee->fresh()->current_quantity);
        $this->assertDecimalSame(15.5, $cocoa->fresh()->current_quantity);
        $this->assertSame(3, $water->fresh()->stock);
        $lineBefore = $order->items()->first()->toArray();

        $latte->update(['name' => 'Latte modificado', 'price' => 18]);
        $latte->ingredients()->updateExistingPivot($milk, ['quantity' => 51]);
        $milkExtra->ingredients()->updateExistingPivot($milk, ['quantity' => 30]);
        $cocoaExtra->delete();
        $water->update(['name' => 'Agua renombrada']);

        $this->cancel($order, fromCut: false)->assertOk();
        $this->assertDecimalSame(200, $milk->fresh()->current_quantity);
        $this->assertDecimalSame(60, $coffee->fresh()->current_quantity);
        $this->assertDecimalSame(20, $cocoa->fresh()->current_quantity);
        $this->assertSame(6, $water->fresh()->stock);
        $this->assertDatabaseHas('inventory_movements', ['type' => 'devolucion', 'ingredient_id' => $milk->id, 'quantity' => 175]);
        $this->assertDatabaseHas('inventory_movements', ['type' => 'devolucion', 'ingredient_id' => $coffee->id, 'quantity' => 10]);
        $this->assertDatabaseHas('inventory_movements', ['type' => 'devolucion', 'ingredient_id' => $cocoa->id, 'quantity' => '4.50']);
        $this->assertSame([['product_id' => $water->id, 'delta' => 3, 'before' => 3, 'after' => 6]], $order->stateChanges()->first()->manual_movements);

        $this->restore($order, 1)->assertOk();
        $this->assertDecimalSame(25, $milk->fresh()->current_quantity);
        $this->assertDecimalSame(50, $coffee->fresh()->current_quantity);
        $this->assertDecimalSame(15.5, $cocoa->fresh()->current_quantity);
        $this->assertSame(3, $water->fresh()->stock);
        $this->assertDatabaseHas('inventory_movements', ['type' => 'reactivacion', 'ingredient_id' => $milk->id, 'quantity' => 175]);
        $this->assertDatabaseHas('inventory_movements', ['type' => 'reactivacion', 'ingredient_id' => $cocoa->id, 'quantity' => '4.50']);
        $this->assertDatabaseCount('inventory_movements', 9);
        $this->assertSame($lineBefore, $order->items()->first()->toArray());
        $this->assertSame($this->register->id, $order->fresh()->cash_register_id);

        $this->cancel($order, version: 2)->assertOk();
        $this->assertDecimalSame(200, $milk->fresh()->current_quantity);
        $this->assertSame(6, $water->fresh()->stock);
    }

    public function test_merma_and_its_reactivation_do_not_move_already_consumed_stock(): void
    {
        $coffee = $this->ingredient('Café', 15);
        $product = $this->recipeProduct('Espresso', [$coffee->id => 15]);
        $water = $this->manualProduct(1);
        $customer = $this->customer(100);
        $order = $this->sell([$this->line($product), $this->line($water)], [
            'payment_method' => 'puntos', 'customer_id' => $customer->id,
        ]);
        $afterSale = 100 - $order->points_used;
        $this->assertSame($afterSale, $customer->fresh()->points);

        $this->cancel($order, action: 'merma')->assertOk();
        $this->assertSame(100, $customer->fresh()->points);
        $this->assertDatabaseHas('orders', ['id' => $order->id, 'status' => 'cancelado', 'cancelled_by' => $this->admin->id, 'cancellation_action' => 'merma']);
        $this->assertNotNull($order->fresh()->cancelled_at);
        $this->assertDatabaseHas('order_state_changes', [
            'order_id' => $order->id, 'reason' => 'Anulación de prueba', 'inventory_action' => 'merma',
            'user_id' => $this->admin->id, 'operation' => 'cancelacion',
        ]);
        $this->restore($order, 1)->assertOk();
        $this->assertSame($afterSale, $customer->fresh()->points);
        $this->restore($order, 1)->assertUnprocessable();
        $this->assertDecimalSame(0, $coffee->fresh()->current_quantity);
        $this->assertSame(0, $water->fresh()->stock);
        $this->assertDatabaseCount('inventory_movements', 1);
        $this->assertDatabaseCount('order_state_changes', 2);
        $this->assertDatabaseCount('vip_point_movements', 3);
        $this->assertDatabaseCount('expenses', 0);
        $this->get(route('inventory_movements.index', ['type' => 'merma']))
            ->assertOk()->assertSee('data-loss-ticket="'.$order->id.'"', false)->assertSee('Anulación de prueba');
        $this->get(route('inventory_movements.index', ['type' => 'reactivacion']))
            ->assertOk()->assertDontSee('data-loss-ticket="'.$order->id.'"', false);
    }

    public function test_legacy_incomplete_inventory_rejects_refund_but_allows_audited_merma(): void
    {
        $product = $this->manualProduct(4);
        $customer = $this->customer(20);
        $order = Order::create([
            'user_id' => $this->employee->id, 'cash_register_id' => $this->register->id,
            'payment_method' => 'puntos', 'status' => 'completado', 'total' => '8.15',
            'customer_id' => $customer->id, 'points_used' => 9,
        ]);
        $order->items()->create(['product_id' => $product->id, 'quantity' => 1, 'unit_price' => '8.15', 'subtotal' => '8.15']);

        $this->cancel($order)->assertUnprocessable()->assertJsonValidationErrors('inventario');
        $this->assertSame('completado', $order->fresh()->status);
        $this->assertDatabaseCount('order_state_changes', 0);

        $this->cancel($order, action: 'merma')->assertOk();
        $this->assertSame(4, $product->fresh()->stock);
        $this->assertDatabaseCount('inventory_movements', 0);
        $this->assertDatabaseHas('order_state_changes', ['order_id' => $order->id, 'inventory_action' => 'merma']);
        $this->assertNull($order->items()->first()->manual_stock_units);
    }

    public function test_ticket_cancelled_before_the_new_ledger_is_not_reactivated_automatically(): void
    {
        $product = $this->manualProduct();
        $order = $this->sell([$this->line($product)]);
        $order->update(['status' => 'cancelado', 'cancellation_action' => 'devolver']);

        $this->restore($order, 0)->assertUnprocessable()->assertJsonValidationErrors('ticket');
        $this->assertSame('cancelado', $order->fresh()->status);
        $this->assertSame(5, $product->fresh()->stock);
        $this->assertDatabaseCount('order_state_changes', 0);
    }

    public function test_reactivation_with_insufficient_ingredient_rolls_back_manual_stock_and_state(): void
    {
        $milk = $this->ingredient('Leche', 40, 'ml');
        $water = $this->manualProduct(3);
        $coffee = $this->recipeProduct('Latte', [$milk->id => 40]);
        $order = $this->sell([$this->line($coffee), $this->line($water)]);
        $this->cancel($order)->assertOk();
        $this->sell([$this->line($coffee)]);

        $this->restore($order, 1)->assertUnprocessable()->assertJsonValidationErrors('inventario');
        $this->assertSame(3, $water->fresh()->stock);
        $this->assertDecimalSame(0, $milk->fresh()->current_quantity);
        $this->assertSame('cancelado', $order->fresh()->status);
        $this->assertDatabaseCount('order_state_changes', 1);
        $this->assertDatabaseCount('inventory_movements', 3);
    }

    public function test_unit_or_mode_changes_need_administrative_review_before_any_restock(): void
    {
        $milk = $this->ingredient('Leche', 40, 'ml');
        $water = $this->manualProduct();
        $coffee = $this->recipeProduct('Latte', [$milk->id => 20]);
        $order = $this->sell([$this->line($coffee), $this->line($water)]);
        $milk->update(['unit' => 'l']);

        $this->cancel($order)->assertUnprocessable()->assertJsonValidationErrors('inventario');
        $this->assertSame(5, $water->fresh()->stock);
        $this->assertDecimalSame(20, $milk->fresh()->current_quantity);
        $milk->update(['unit' => 'ml']);
        $water->update(['use_dynamic_stock' => true]);
        $this->cancel($order)->assertUnprocessable()->assertJsonValidationErrors('inventario');
        $this->assertSame('completado', $order->fresh()->status);
        $this->assertDatabaseCount('order_state_changes', 0);
    }

    public function test_cancellation_refunds_used_points_and_reactivation_spends_them_once(): void
    {
        $customer = $this->customer(15);
        $product = $this->manualProduct(6, '9.00');
        $order = $this->sell([$this->line($product)], ['payment_method' => 'puntos', 'customer_id' => $customer->id]);

        $this->assertSame(6, $customer->fresh()->points);
        $this->cancel($order)->assertOk();
        $this->assertSame(15, $customer->fresh()->points);
        $this->cancel($order)->assertUnprocessable();
        $this->restore($order, 1)->assertOk();
        $this->assertSame(6, $customer->fresh()->points);
        $this->restore($order, 1)->assertUnprocessable();
        $this->cancel($order)->assertUnprocessable();

        $this->assertDatabaseCount('vip_point_movements', 3);
        $this->assertDatabaseHas('vip_point_movements', ['order_id' => $order->id, 'type' => 'canje', 'points' => -9]);
        $this->assertDatabaseHas('vip_point_movements', ['order_id' => $order->id, 'type' => 'canje_restituido', 'points' => 9, 'customer_id' => $customer->id, 'user_id' => $this->admin->id]);
        $this->assertDatabaseHas('vip_point_movements', ['order_id' => $order->id, 'type' => 'canje_reactivado', 'points' => -9]);
        $this->assertSame(2, $order->fresh()->lifecycle_version);
        $this->assertSame(5, $product->fresh()->stock);
    }

    public function test_earnings_reversal_supports_a_ticket_with_both_point_components(): void
    {
        $customer = $this->customer(20);
        $product = $this->manualProduct(6, '30.00');
        $order = $this->sell([$this->line($product)], ['customer_id' => $customer->id]);
        $this->assertSame(23, $customer->fresh()->points);
        $this->cancel($order)->assertOk();
        $this->assertSame(20, $customer->fresh()->points);
        $this->restore($order, 1)->assertUnprocessable();
        $this->assertSame(20, $customer->fresh()->points);

        // Las ventas actuales eligen un medio. Esta orden ficticia comprueba un histórico con ambos componentes.
        $imported = Order::create([
            'user_id' => $this->employee->id, 'cash_register_id' => $this->register->id,
            'payment_method' => 'puntos', 'total' => 30, 'status' => 'completado',
            'customer_id' => $customer->id, 'points_earned' => 3, 'points_used' => 5,
        ]);
        $this->cancel($imported, action: 'merma')->assertOk();
        $this->assertSame(22, $customer->fresh()->points);
        $this->restore($imported, 1)->assertOk();
        $this->assertSame(20, $customer->fresh()->points);
        $this->assertSame([5, -3, -5, 3], $imported->pointMovements()->orderBy('id')->pluck('points')->all());
    }

    public function test_spent_restituted_points_prevent_reactivation_without_partial_changes(): void
    {
        $customer = $this->customer(10);
        $product = $this->manualProduct(6, '10.00');
        $vip = ['payment_method' => 'puntos', 'customer_id' => $customer->id];
        $order = $this->sell([$this->line($product)], $vip);
        $this->cancel($order)->assertOk();
        $this->sell([$this->line($product)], $vip);

        $this->restore($order, 1)->assertUnprocessable()->assertJsonValidationErrors('vip');
        $this->assertSame(0, $customer->fresh()->points);
        $this->assertSame(5, $product->fresh()->stock);
        $this->assertSame('cancelado', $order->fresh()->status);
        $this->assertDatabaseCount('vip_point_movements', 3);
        $this->assertDatabaseCount('order_state_changes', 1);
    }

    public function test_missing_vip_identity_and_balance_overflow_block_ticket_changes(): void
    {
        $product = $this->manualProduct(6, '10.00');
        $customer = $this->customer(10);
        $order = $this->sell([$this->line($product)], ['payment_method' => 'puntos', 'customer_id' => $customer->id]);
        $customer->forceFill(['points' => Customer::MAX_POINTS])->save();

        $this->cancel($order)->assertUnprocessable()->assertJsonValidationErrors('vip');
        $this->assertSame(Customer::MAX_POINTS, $customer->fresh()->points);
        $this->assertSame(5, $product->fresh()->stock);

        $order->update(['customer_id' => null]);
        $this->cancel($order, action: 'merma')->assertUnprocessable()->assertJsonValidationErrors('vip');
        $this->assertDatabaseCount('order_state_changes', 0);
        $this->assertDatabaseCount('vip_point_movements', 1);
    }

    public function test_failure_recalculating_cash_rolls_back_ledger_and_inventory(): void
    {
        Exceptions::fake();
        $customer = $this->customer(10);
        $coffee = $this->ingredient('Café', 25);
        $product = $this->manualProduct(6, '10.00');
        $extra = $this->extra($product, [$coffee->id => 10], '0.00');
        $order = $this->sell([$this->line($product, 1, [['id' => $extra->id]])], ['payment_method' => 'puntos', 'customer_id' => $customer->id]);
        $this->failWrite('rollback_corte', 'UPDATE OF expected_amount', 'cash_registers', 'test_abort_corte');

        $this->cancel($order)->assertStatus(500)->assertDontSee('test_abort_corte')->assertDontSee('SQLSTATE');
        Exceptions::assertReported(QueryException::class);
        $this->assertDecimalSame(15, $coffee->fresh()->current_quantity);
        $this->assertSame(5, $product->fresh()->stock);
        $this->assertSame(0, $customer->fresh()->points);
        $this->assertSame('completado', $order->fresh()->status);
        $this->assertDatabaseCount('order_state_changes', 0);
        $this->assertDatabaseCount('cash_register_adjustments', 0);
        $this->assertDatabaseCount('vip_point_movements', 1);
        $this->assertDatabaseCount('inventory_movements', 1);
        $this->assertNull($this->register->fresh()->expected_amount);
    }

    public function test_roles_password_motive_and_register_membership_are_enforced(): void
    {
        $product = $this->manualProduct();
        $order = $this->sell([$this->line($product)]);
        $different = CashRegister::create(['user_id' => $this->admin->id, 'status' => 'cerrada', 'opened_at' => now()->subHour(), 'closed_at' => now()]);
        $path = route('cash_registers.cut.cancel_order', [$different, $order]);
        $this->postJson($path, $this->cancelData(0, 'devolver'))->assertUnprocessable()->assertJsonValidationErrors('ticket');
        $this->postJson(route('cash_registers.cancel_order', $order), array_replace($this->cancelData(0, 'merma'), ['admin_password' => bin2hex(random_bytes(16))]))
            ->assertUnprocessable()->assertJsonValidationErrors('admin_password');
        $this->postJson(route('cash_registers.cancel_order', $order), array_replace($this->cancelData(0, 'merma'), ['cancellation_reason' => '  ']))
            ->assertUnprocessable()->assertJsonValidationErrors('cancellation_reason');

        $this->actingAs($this->employee);
        $this->cancel($order, fromCut: false)->assertForbidden();
        $this->restore($order, 0)->assertForbidden();
        $manager = User::factory()->create(['role' => 'gerente', 'active' => true, 'password' => $this->confirmation]);
        $this->actingAs($manager);
        $this->cancel($order)->assertForbidden();
        $this->cancel($order, action: 'merma', fromCut: false)->assertOk();
        $this->assertSame($manager->id, $order->fresh()->cancelled_by);
        $this->assertDatabaseCount('order_state_changes', 1);
    }

    public function test_catalog_deletes_cannot_remove_the_historical_ticket_graph(): void
    {
        $coffee = $this->ingredient('Café', 40);
        $product = $this->recipeProduct('Café', [$coffee->id => 10]);
        $order = $this->sell([$this->line($product)]);

        $this->delete(route('products.force-delete', $product))->assertRedirect()->assertSessionHas('error');
        $this->delete(route('ingredients.force-delete', $coffee))->assertRedirect()->assertSessionHas('error');
        foreach ([$product, $coffee, $this->category, $this->admin] as $record) {
            try {
                DB::transaction(fn () => $record->delete());
                $this->fail('Se permitió eliminar un registro asociado a ventas.');
            } catch (QueryException $exception) {
                $this->assertSame(DB::getDriverName() === 'pgsql' ? '23503' : '23000', $exception->getCode());
            }
        }

        $this->assertDatabaseHas('orders', ['id' => $order->id]);
        $this->assertDatabaseCount('order_items', 1);
        $this->assertDatabaseCount('order_item_consumptions', 1);
    }

    private function sell(array $items, array $payment = []): Order
    {
        if ($payment === []) {
            $this->reactivationCustomer ??= $this->customer(5000);
            $payment = ['payment_method' => 'puntos', 'customer_id' => $this->reactivationCustomer->id];
        }
        $response = $this->postJson(route('pos.store'), $payment + ['payment_method' => 'tarjeta', 'items' => $items])->assertOk();

        return Order::findOrFail($response->json('order_id'));
    }

    private function cancel(Order $order, int $version = 0, string $action = 'devolver', bool $fromCut = true): TestResponse
    {
        $url = $fromCut
            ? route('cash_registers.cut.cancel_order', [$this->register, $order])
            : route('cash_registers.cancel_order', $order);

        return $this->postJson($url, $this->cancelData($version, $action));
    }

    private function cancelData(int $version, string $action): array
    {
        return ['admin_password' => $this->confirmation, 'version' => $version, 'cancellation_reason' => 'Anulación de prueba', 'action_type' => $action];
    }

    private function restore(Order $order, int $version): TestResponse
    {
        return $this->patchJson(route('cash_registers.cut.restore_order', [$this->register, $order]), [
            'admin_password' => $this->confirmation, 'restore_reason' => 'Reactivación de prueba', 'version' => $version,
        ]);
    }
}

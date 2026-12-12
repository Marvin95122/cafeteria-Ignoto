<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\CreatesSaleFixtures;
use Tests\TestCase;

class CashRegisterIntegrityTest extends TestCase
{
    use CreatesSaleFixtures, RefreshDatabase;

    private User $admin;
    private string $password;
    private CashRegister $register;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createSaleFixtures();
        $this->register = CashRegister::sole();
        $this->password = bin2hex(random_bytes(24));
        $this->admin = User::factory()->create(['role' => 'admin', 'active' => true, 'password' => $this->password]);
        $this->actingAs($this->admin);
    }

    public function test_checkout_stores_register_id_and_rejects_a_stale_shift(): void
    {
        $product = $this->manualProduct();
        $data = ['items' => [$this->line($product)], 'payment_method' => 'tarjeta', 'cash_register_id' => $this->register->id];
        $response = $this->postJson(route('pos.store'), $data)->assertOk();

        $this->assertDatabaseHas('orders', ['id' => $response->json('order_id'), 'cash_register_id' => $this->register->id]);
        $this->postJson(route('cash_registers.close'), ['cash_register_id' => $this->register->id, 'actual_amount' => 0])->assertOk();
        $this->postJson(route('pos.store'), $data)->assertUnprocessable();
        $this->postJson(route('cash_registers.open'), ['opening_amount' => 50])->assertOk();
        $new = CashRegister::onlyOpen();
        $this->postJson(route('pos.store'), $data)->assertUnprocessable();
        $this->postJson(route('cash_registers.close'), ['cash_register_id' => $this->register->id, 'actual_amount' => 500])->assertUnprocessable();

        $this->assertSame('abierta', $new->fresh()->status);
        $this->assertSame(5, $product->fresh()->stock);
        $this->assertDatabaseCount('orders', 1);
    }

    public function test_close_ignores_expected_input_separates_payments_and_keeps_original_snapshot(): void
    {
        $this->register->update(['opening_amount' => '100.10']);
        $product = $this->manualProduct(8, '30.35');
        $customer = $this->customer(100);
        $cash = $this->postJson(route('pos.store'), ['items' => [$this->line($product)], 'payment_method' => 'efectivo', 'cash_received' => '40.00'])->assertOk();
        $this->postJson(route('pos.store'), ['items' => [$this->line($product)], 'payment_method' => 'tarjeta'])->assertOk();
        $this->postJson(route('pos.store'), ['items' => [$this->line($product)], 'payment_method' => 'puntos', 'customer_id' => $customer->id])->assertOk();
        $expense = ['description' => 'Compra de prueba', 'category' => 'Insumos', 'user_id' => $this->admin->id];
        $this->register->expenses()->create($expense + ['amount' => '5.12', 'status' => 'activo']);
        $this->register->expenses()->create($expense + ['amount' => '7.45', 'status' => 'cancelado']);
        $this->postJson(route('cash_registers.close'), [
            'cash_register_id' => $this->register->id, 'actual_amount' => '125.20', 'expected_amount' => '1.00', 'notes' => 'Conteo original',
        ])->assertOk();
        $closed = $this->register->fresh();
        $snapshot = $closed->closing_snapshot;
        $this->assertSame('125.33', $snapshot['expected_amount']);
        $this->assertSame('-0.13', $snapshot['difference_amount']);
        $this->assertSame('125.20', $snapshot['actual_amount']);
        $this->assertSame('Conteo original', $snapshot['notes']);
        $this->assertSame($this->admin->id, $snapshot['closed_by']);
        $this->postJson(route('cash_registers.close'), ['cash_register_id' => $closed->id, 'actual_amount' => 0])->assertUnprocessable();

        $order = Order::findOrFail($cash->json('order_id'));
        $this->postJson(route('cash_registers.open'), ['opening_amount' => '100.00'])->assertOk();
        $this->postJson(route('cash_registers.cut.cancel_order', [$closed, $order]), [
            'admin_password' => $this->password, 'cancellation_reason' => 'Corrección de prueba',
            'version' => 0, 'action_type' => 'devolver', 'payout_register_id' => CashRegister::onlyOpen()->id,
        ])->assertOk();
        $this->assertDatabaseHas('cash_registers', ['id' => $closed->id, 'expected_amount' => '125.33', 'actual_amount' => '125.20', 'difference_amount' => '-0.13']);
        $this->assertSame($snapshot, $closed->fresh()->closing_snapshot);
        $this->assertDatabaseHas('cash_register_adjustments', [
            'cash_register_id' => $closed->id, 'field_name' => "Ticket #{$order->id}", 'old_value' => 'completado', 'new_value' => 'cancelado · devolver',
        ]);
        $this->patchJson(route('cash_registers.cut.restore_order', [$closed, $order]), [
            'admin_password' => $this->password, 'restore_reason' => 'Restauración de prueba', 'version' => 1,
        ])->assertUnprocessable()->assertJsonValidationErrors('ticket');
        $this->assertDatabaseHas('cash_registers', ['id' => $closed->id, 'expected_amount' => '125.33', 'difference_amount' => '-0.13']);
        $this->assertSame($snapshot, $closed->fresh()->closing_snapshot);
        $this->assertSame($closed->id, $order->fresh()->cash_register_id);

        $this->patchJson(route('cash_registers.adjust', $closed), [
            'admin_password' => $this->password, 'adjustment_reason' => 'Verificación física', 'opening_amount' => '100.10',
            'actual_amount' => '125.33', 'notes' => 'Conteo revisado',
        ])->assertOk();
        $this->assertDatabaseHas('cash_registers', ['id' => $closed->id, 'actual_amount' => '125.33', 'difference_amount' => '0.00']);
        $this->assertSame($snapshot, $closed->fresh()->closing_snapshot);
    }

    public function test_reports_use_permanent_links_and_keep_unassigned_orders_visible(): void
    {
        $this->register->update(['opened_at' => now()->subMinute(), 'opening_amount' => 50]);
        $other = CashRegister::create([
            'user_id' => $this->admin->id, 'status' => 'cerrada', 'opened_at' => now()->subHour(), 'closed_at' => now()->addMinute(),
        ]);
        $product = $this->manualProduct();
        $this->postJson(route('pos.store'), ['items' => [$this->line($product)], 'payment_method' => 'efectivo', 'cash_received' => 10])->assertOk();
        $unassigned = Order::create(['user_id' => $this->employee->id, 'total' => 600, 'payment_method' => 'efectivo', 'status' => 'completado']);

        $this->get(route('cash_registers.show', $this->register))->assertOk()->assertViewHas('stats',
            fn (array $stats) => $stats['expected_cash'] === '58.15' && $stats['total_tickets'] === 1);
        $this->get(route('cash_registers.show', $other))->assertOk()->assertViewHas('stats',
            fn (array $stats) => $stats['expected_cash'] === '0.00' && $stats['total_tickets'] === 0);
        $this->get(route('reports.cash', ['period' => 'today']))
            ->assertOk()->assertViewHas('salesCashTotal', 8.15);
        $this->get(route('reports.sales', ['period' => 'today']))->assertOk()->assertSee('600.00');
        $this->get(route('cash_registers.index'))->assertOk()->assertSee('Tickets sin turno verificable')->assertSee('Ticket #'.$unassigned->id);

        $this->postJson(route('cash_registers.cancel_order', $unassigned), [
            'action_type' => 'merma', 'admin_password' => $this->password, 'version' => 0, 'cancellation_reason' => 'Resolución histórica',
        ])->assertUnprocessable();
        $this->assertDatabaseMissing('order_state_changes', ['order_id' => $unassigned->id]);
        $this->assertNull($unassigned->fresh()->cash_register_id);
    }

    public function test_opening_and_bulk_expenses_respect_cash_and_leave_physical_count_for_close(): void
    {
        $ingredient = $this->ingredient('Insumo', 20);
        $this->postJson(route('cash_registers.open'), ['opening_amount' => 10])->assertUnprocessable();
        $this->assertDatabaseCount('cash_registers', 1);
        $items = [['ingredient_id' => $ingredient->id, 'quantity' => 20, 'input_unit' => 'g', 'cost' => '3.25']];
        $this->post(route('inventory_movements.store_bulk'), ['items' => $items, 'register_expense' => '1'])
            ->assertRedirectToRoute('inventory_movements.index');
        $this->assertDecimalSame(40, $ingredient->fresh()->current_quantity);
        $this->assertNull($this->register->fresh()->actual_amount);
        $this->assertDatabaseHas('expenses', ['cash_register_id' => $this->register->id, 'amount' => '3.25', 'status' => 'activo']);

        $this->postJson(route('cash_registers.close'), ['cash_register_id' => $this->register->id, 'actual_amount' => 0])->assertOk();
        $this->assertSame('-3.25', $this->register->fresh()->closing_snapshot['expected_amount']);
        $this->postJson(route('inventory_movements.store_bulk'), ['items' => $items, 'register_expense' => true])->assertUnprocessable();
        $this->assertDecimalSame(40, $ingredient->fresh()->current_quantity);
        $this->assertDatabaseCount('expenses', 1);
    }

    public function test_expense_reversal_recalculates_a_closed_shift_and_rejects_replayed_forms(): void
    {
        $this->register->update(['opening_amount' => 50]);
        $expense = $this->register->expenses()->create([
            'user_id' => $this->admin->id, 'description' => 'Compra ficticia', 'category' => 'Insumos', 'amount' => '8.25', 'status' => 'activo',
        ]);
        $this->postJson(route('cash_registers.close'), ['cash_register_id' => $this->register->id, 'actual_amount' => '41.75'])->assertOk();
        $snapshot = $this->register->fresh()->closing_snapshot;
        $cancel = ['admin_password' => $this->password, 'version' => 0, 'cancellation_reason' => 'Anulación de prueba'];

        $path = route('cash_registers.cut.cancel_expense', [$this->register, $expense]);
        $this->deleteJson($path, $cancel)->assertOk();
        $this->assertDatabaseHas('cash_registers', ['id' => $this->register->id, 'expected_amount' => '50.00', 'difference_amount' => '-8.25']);
        $this->patchJson(route('cash_registers.cut.restore_expense', [$this->register, $expense]), [
            'admin_password' => $this->password, 'version' => 1, 'restore_reason' => 'Restauración de prueba',
        ])->assertOk();
        $this->deleteJson($path, $cancel)->assertUnprocessable()->assertJsonValidationErrors('gasto');
        $this->assertDatabaseHas('cash_registers', ['id' => $this->register->id, 'expected_amount' => '41.75', 'difference_amount' => 0]);
        $this->assertSame($snapshot, $this->register->fresh()->closing_snapshot);
        $this->assertSame(2, $expense->fresh()->lifecycle_version);
    }

    public function test_stale_vip_form_cannot_overwrite_a_newer_sale_balance(): void
    {
        $customer = $this->customer(9);
        $product = $this->manualProduct(6, '1.20');
        $this->postJson(route('pos.store'), ['items' => [$this->line($product)], 'payment_method' => 'puntos', 'customer_id' => $customer->id])->assertOk();
        $form = ['name' => 'Cliente de prueba editado', 'phone' => $customer->phone, 'points_before' => 9, 'active' => '1'];
        $this->put(route('vip.customer.update', $customer), $form + ['points' => 9])->assertRedirectToRoute('vip.index');
        $this->assertSame(7, $customer->fresh()->points);
        $this->putJson(route('vip.customer.update', $customer), $form + ['points' => 20])
            ->assertUnprocessable()->assertJsonValidationErrors('points');
        $this->assertSame(7, $customer->fresh()->points);
    }
}

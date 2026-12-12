<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\CreatesSaleFixtures;
use Tests\TestCase;

class InventoryHistoryIntegrityTest extends TestCase
{
    use CreatesSaleFixtures, RefreshDatabase;

    private string $password;
    private CashRegister $register;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createSaleFixtures();
        $this->register = CashRegister::sole();
        $this->password = bin2hex(random_bytes(24));
        $this->actingAs(User::factory()->create(['role' => 'admin', 'active' => true, 'password' => $this->password]));
    }

    #[DataProvider('historyDamage')]
    public function test_incomplete_or_altered_history_blocks_a_return_without_side_effects(string $damage): void
    {
        $milk = $this->ingredient('Leche', 500, 'ml');
        $coffee = $this->ingredient('Café', 100);
        $product = $this->recipeProduct('Latte', [$milk->id => 50, $coffee->id => 10]);
        $extra = $this->extra($product, [$milk->id => 25]);
        $manual = $this->manualProduct(6);
        $customer = $this->customer(100);
        $order = $this->sell([
            $this->line($manual),
            $this->line($product, 2, [['id' => $extra->id]]),
            $this->line($product),
        ], $customer->id);
        [$manualLine, $multipleUnits, $single] = $order->items()->orderBy('id')->get();
        $base = fn ($line) => $line->consumptions()->whereNull('extra_id')->where('ingredient_id', $coffee->id);
        $addon = fn () => $multipleUnits->consumptions()->where('extra_id', $extra->id);

        match ($damage) {
            'base' => $base($single)->delete(),
            'extra' => $addon()->delete(),
            'all' => $single->consumptions()->delete(),
            'multiple' => $base($multipleUnits)->delete(),
            'amount' => $base($multipleUnits)->update(['quantity' => '22.00']),
            'unit' => $base($single)->update(['unit' => 'ml']),
            'negative' => $base($multipleUnits)->update(['quantity' => '-20.00']),
            'duplicate' => $multipleUnits->consumptions()->create($base($multipleUnits)->firstOrFail()->getAttributes()),
            'different_extra' => $addon()->update(['extra_id' => $extra->id + 99]),
            'extra_snapshot' => $multipleUnits->update(['extras' => null]),
            'manual_units' => $manualLine->update(['manual_stock_units' => 2]),
            'missing_line' => $single->delete(),
            'removed_extra' => (function () use ($extra, $addon) {
                $extra->delete();
                $addon()->delete();
            })(),
        };

        $state = $this->state($order);
        $this->assertFalse($order->fresh()->hasInventoryHistory());
        $this->cancel($order)->assertUnprocessable()->assertJsonValidationErrors('inventario');
        $this->assertSame($state, $this->state($order));
        $this->assertSame('completado', $order->fresh()->status);
    }

    public static function historyDamage(): array
    {
        $cases = [
            'base', 'extra', 'all', 'multiple', 'amount', 'unit', 'negative', 'duplicate',
            'different_extra', 'extra_snapshot', 'manual_units', 'missing_line', 'removed_extra',
        ];

        return array_combine($cases, array_map(fn (string $case) => [$case], $cases));
    }

    public function test_retired_product_changed_recipe_and_deleted_extras_keep_the_original_verified_return(): void
    {
        $milk = $this->ingredient('Leche', 300, 'ml');
        $coffee = $this->ingredient('Café', 60);
        $product = $this->recipeProduct('Latte', [$milk->id => 50, $coffee->id => 10]);
        $extra = $this->extra($product, [$milk->id => 25]);
        $extraWithoutIngredients = $this->extra($product);
        $manual = $this->manualProduct(5);

        $order = $this->sell([
            $this->line($product, 2, [['id' => $extra->id], ['id' => $extraWithoutIngredients->id]]),
            $this->line($manual, 2),
        ]);

        $product->ingredients()->sync([$coffee->id => ['quantity' => 3]]);
        $product->update(['name' => 'Producto renombrado', 'active' => false]);
        $manual->update(['active' => false]);
        $extra->delete();
        $extraWithoutIngredients->delete();

        $this->assertTrue($order->fresh()->hasInventoryHistory());
        $this->cancel($order)->assertOk();
        $this->assertDecimalSame(300, $milk->fresh()->current_quantity);
        $this->assertDecimalSame(60, $coffee->fresh()->current_quantity);
        $this->assertSame(5, $manual->fresh()->stock);
        $this->assertDatabaseHas('inventory_movements', ['type' => 'devolucion', 'ingredient_id' => $milk->id, 'quantity' => 150]);
        $this->assertDatabaseHas('inventory_movements', ['type' => 'devolucion', 'ingredient_id' => $coffee->id, 'quantity' => 20]);
    }

    public function test_an_old_ticket_with_apparently_complete_rows_is_not_treated_as_verified(): void
    {
        $ingredient = $this->ingredient('Café', 100);
        $product = $this->recipeProduct('Espresso', [$ingredient->id => 12]);
        $order = $this->sell([$this->line($product, 2)]);
        // Simular una venta de Etapa 3, con filas pero sin un manifiesto independiente.
        $order->inventoryManifest()->delete();

        $this->cancel($order)->assertUnprocessable()->assertJsonValidationErrors('inventario');
        $this->assertDecimalSame(76, $ingredient->fresh()->current_quantity);
        $this->cancel($order, 'merma')->assertOk();
        $this->assertDecimalSame(76, $ingredient->fresh()->current_quantity);
        $this->assertDatabaseHas('order_state_changes', ['order_id' => $order->id, 'inventory_action' => 'merma']);
        $this->assertDatabaseCount('inventory_movements', 1);
    }

    public function test_reactivation_of_a_return_checks_the_manifest_again(): void
    {
        $ingredient = $this->ingredient('Café', 100);
        $product = $this->recipeProduct('Espresso', [$ingredient->id => 12]);
        $order = $this->sell([$this->line($product)]);
        $this->cancel($order)->assertOk();
        $order->items()->first()->consumptions()->delete();
        $before = $this->state($order);

        $this->patchJson(route('cash_registers.cut.restore_order', [$this->register, $order]), [
            'admin_password' => $this->password, 'version' => 1, 'restore_reason' => 'Reactivación ficticia',
        ])->assertUnprocessable()->assertJsonValidationErrors('inventario');
        $this->assertSame($before, $this->state($order));
        $this->assertSame('cancelado', $order->fresh()->status);
    }

    private function sell(array $items, ?int $customer = null): Order
    {
        $response = $this->postJson(route('pos.store'), [
            'items' => $items, 'payment_method' => 'puntos', 'customer_id' => $customer ?? $this->customer(5000)->id,
        ])->assertOk();

        return Order::findOrFail($response->json('order_id'));
    }

    private function cancel(Order $order, string $action = 'devolver'): TestResponse
    {
        return $this->postJson(route('cash_registers.cut.cancel_order', [$this->register, $order]), [
            'admin_password' => $this->password, 'version' => 0, 'cancellation_reason' => 'Anulación ficticia', 'action_type' => $action,
        ]);
    }

    private function state(Order $order): array
    {
        return [
            $order->fresh()->getAttributes(),
            DB::table('products')->orderBy('id')->pluck('stock')->all(),
            DB::table('ingredients')->orderBy('id')->pluck('current_quantity')->all(),
            DB::table('customers')->orderBy('id')->pluck('points')->all(),
            DB::table('inventory_movements')->count(),
            DB::table('vip_point_movements')->count(),
            DB::table('order_state_changes')->count(),
            DB::table('cash_register_adjustments')->count(),
            $this->register->fresh()->expected_amount,
        ];
    }
}

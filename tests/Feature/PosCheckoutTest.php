<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\InventoryMovement;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Setting;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\CreatesSaleFixtures;
use Tests\TestCase;

class PosCheckoutTest extends TestCase
{
    use CreatesSaleFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createSaleFixtures();
        $this->actingAs($this->employee);
    }

    public function test_manual_sale_and_card_charge_use_the_catalog_totals(): void
    {
        $water = $this->manualProduct();

        $this->charge([$this->line($water, 2)], ['total' => '0.01', 'cash_received' => 500, 'cash_change' => 500])
            ->assertOk()->assertJson([
                'success' => true, 'total' => '16.30', 'cash_received' => null, 'cash_change' => null,
            ]);

        $this->assertSame(4, $water->fresh()->stock);
        $this->assertDatabaseHas('orders', ['total' => '16.30', 'payment_method' => 'tarjeta', 'cash_received' => null, 'cash_change' => null]);
        $this->assertDatabaseHas('order_items', ['product_name' => 'Agua', 'product_id' => $water->id, 'quantity' => 2, 'manual_stock_units' => 2, 'subtotal' => '16.30']);
        $this->assertDatabaseCount('order_item_consumptions', 0);
        $this->assertDatabaseCount('inventory_movements', 0);
    }

    public function test_recipe_sale_records_exact_decimal_quantities_and_retains_legacy_fraction(): void
    {
        $coffee = $this->ingredient('Café', '0.305');
        $product = $this->recipeProduct('Café corto', [$coffee->id => '0.10']);

        $this->charge([$this->line($product, 3)])->assertOk();
        $this->assertDatabaseHas('ingredients', ['id' => $coffee->id, 'current_quantity' => '0.005']);
        $this->assertSame(0, $product->fresh()->calculated_stock);
        $this->assertDatabaseHas('order_item_consumptions', ['ingredient_id' => $coffee->id, 'unit' => 'g', 'quantity' => '0.30', 'extra_id' => null]);
        $this->assertDatabaseHas('inventory_movements', ['ingredient_id' => $coffee->id, 'quantity' => '0.30', 'type' => 'venta']);
    }

    public function test_shared_ingredients_and_extras_are_debited_once_per_ingredient(): void
    {
        $milk = $this->ingredient('Leche', 200, 'ml');
        $coffee = $this->ingredient('Café', 60);
        $latte = $this->recipeProduct('Latte', [$milk->id => 50], '30.15');
        $cortado = $this->recipeProduct('Cortado', [$milk->id => 25, $coffee->id => 10], '20.00');
        $extra = $this->extra($latte, [$milk->id => 25], '3.20');
        $this->charge([$this->line($latte, 2, [['id' => $extra->id]]), $this->line($cortado)])
            ->assertOk()->assertJsonPath('total', '86.70');

        $this->assertDatabaseHas('ingredients', ['id' => $milk->id, 'current_quantity' => 25]);
        $this->assertDatabaseHas('ingredients', ['id' => $coffee->id, 'current_quantity' => 50]);
        $this->assertDatabaseCount('inventory_movements', 2);
        $this->assertDatabaseHas('inventory_movements', ['ingredient_id' => $milk->id, 'quantity' => 175]);
        $this->assertDatabaseHas('inventory_movements', ['ingredient_id' => $coffee->id, 'quantity' => 10]);
        $this->assertDatabaseHas('order_item_consumptions', ['ingredient_id' => $milk->id, 'extra_id' => $extra->id, 'unit' => 'ml', 'quantity' => 50]);
        $this->assertDatabaseCount('order_item_consumptions', 4);
    }

    public function test_multiple_lines_for_the_same_product_reserve_the_sum(): void
    {
        $product = $this->manualProduct(5);

        $this->charge([$this->line($product, 3), $this->line($product, 2)])->assertOk()->assertJsonPath('total', '40.75');

        $this->assertDatabaseCount('order_items', 2);
        $this->assertSame(0, $product->fresh()->stock);
    }

    public function test_two_products_cannot_spend_the_same_ingredient_in_one_cart(): void
    {
        $coffee = $this->ingredient('Café', 15);
        $first = $this->recipeProduct('Primero', [$coffee->id => 10]);
        $second = $this->recipeProduct('Segundo', [$coffee->id => 10]);

        $this->charge([$this->line($first), $this->line($second)])->assertUnprocessable()->assertJsonValidationErrors('items');

        $this->assertNoSale();
        $this->assertSame(15, $coffee->fresh()->current_quantity);
    }

    public function test_manual_product_can_consume_an_extra_recipe_with_more_than_one_component(): void
    {
        $water = $this->manualProduct();
        $lemon = $this->ingredient('Limón', 60, 'ml');
        $mint = $this->ingredient('Menta', 10);
        $extra = $this->extra($water, [$lemon->id => 10, $mint->id => '1.25'], '2.50');

        $this->charge([$this->line($water, 2, [['id' => $extra->id]])])->assertOk()->assertJsonPath('total', '21.30');

        $this->assertSame(4, $water->fresh()->stock);
        $this->assertSame(40, $lemon->fresh()->current_quantity);
        $this->assertSame(7.5, $mint->fresh()->current_quantity);
        $this->assertDatabaseCount('order_item_consumptions', 2);
        $this->assertDatabaseCount('inventory_movements', 2);
    }

    public function test_insufficient_extra_rolls_back_points_and_all_stock_across_lines(): void
    {
        $water = $this->manualProduct();
        $sugar = $this->ingredient('Azúcar', 30);
        $coffee = $this->ingredient('Café', 10);
        $first = $this->recipeProduct('Primero', [$sugar->id => 10]);
        $extra = $this->extra($water, [$coffee->id => 15]);
        $customer = $this->customer(100);

        $this->charge([$this->line($first), $this->line($water, 1, [['id' => $extra->id]])], [
            'payment_method' => 'puntos', 'customer_id' => $customer->id,
        ])->assertUnprocessable()->assertJsonPath('message', 'Inventario insuficiente de Café.');

        $this->assertNoSale();
        $this->assertSame(6, $water->fresh()->stock);
        $this->assertSame(30, $sugar->fresh()->current_quantity);
        $this->assertSame(10, $coffee->fresh()->current_quantity);
        $this->assertSame(100, $customer->fresh()->points);
    }

    public function test_an_extra_cannot_spend_ingredient_reserved_by_other_lines(): void
    {
        $milk = $this->ingredient('Leche', 60, 'ml');
        $latte = $this->recipeProduct('Latte', [$milk->id => 50]);
        $water = $this->manualProduct();
        $extra = $this->extra($water, [$milk->id => 15]);

        $this->charge([$this->line($latte), $this->line($water, 1, [['id' => $extra->id]])])
            ->assertUnprocessable()->assertJsonPath('message', 'Inventario insuficiente de Leche.');
        $this->assertNoSale();
        $this->assertSame(60, $milk->fresh()->current_quantity);
        $this->assertSame(6, $water->fresh()->stock);
    }

    #[DataProvider('unavailableExtras')]
    public function test_unavailable_extra_is_rejected(string $case): void
    {
        $product = $this->manualProduct();
        $extra = $this->extra($product);
        $extras = [['id' => $extra->id]];

        match ($case) {
            'catálogo' => $extra->update(['active' => false]),
            'pivote' => $product->extras()->updateExistingPivot($extra->id, ['active' => false]),
            'pertenencia' => $product->extras()->detach($extra->id),
            'faltante' => $extras[0]['id'] = $extra->id + 10,
            'duplicado' => $extras[] = $extras[0],
        };

        $this->charge([$this->line($product, 1, $extras)])->assertUnprocessable()->assertJsonValidationErrors('items');
        $this->assertNoSale();
        $this->assertSame(6, $product->fresh()->stock);
    }

    public static function unavailableExtras(): array
    {
        return array_map(fn ($case) => [$case], array_combine(
            ['inactivo', 'pivote inactivo', 'ajeno', 'inexistente', 'duplicado'],
            ['catálogo', 'pivote', 'pertenencia', 'faltante', 'duplicado']
        ));
    }

    public function test_inactive_and_missing_products_are_rejected(): void
    {
        $product = $this->manualProduct();
        $product->update(['active' => false]);

        $this->charge([$this->line($product)])->assertUnprocessable()->assertJsonValidationErrors('items');
        $this->charge([['product_id' => $product->id + 1, 'quantity' => 1]])->assertUnprocessable()->assertJsonValidationErrors('items');

        $this->assertNoSale();
        $this->assertSame(6, $product->fresh()->stock);
    }

    public function test_recipe_with_no_ingredients_or_an_inactive_ingredient_is_blocked(): void
    {
        $product = $this->recipeProduct('Receta pendiente', []);
        $this->charge([$this->line($product)])->assertUnprocessable()->assertJsonValidationErrors('items');
        $ingredient = $this->ingredient('Café retirado', 100);
        $product->ingredients()->attach($ingredient, ['quantity' => 10]);
        $ingredient->update(['active' => false]);

        $this->assertSame(0, $product->fresh()->calculated_stock);
        $this->charge([$this->line($product)])->assertUnprocessable()->assertJsonValidationErrors('items');
        $this->assertNoSale();
    }

    #[DataProvider('invalidUnits')]
    public function test_invalid_sale_quantity_is_rejected(mixed $quantity): void
    {
        $product = $this->manualProduct();

        $this->charge([$this->line($product, $quantity)])->assertUnprocessable()
            ->assertJsonValidationErrors('items.0.quantity')
            ->assertJsonPath('message', 'La cantidad de cada producto debe ser un entero positivo.');
        $this->assertNoSale();
        $this->assertSame(6, $product->fresh()->stock);
    }

    public static function invalidUnits(): array
    {
        return ['cero' => [0], 'negativa' => [-1], 'decimal' => [1.25], 'booleana' => [true]];
    }

    public function test_prices_names_and_cash_change_are_rebuilt_for_cash(): void
    {
        $product = $this->manualProduct(6, '0.10');
        $extra = $this->extra($product);
        $line = $this->line($product, 3, [['id' => $extra->id, 'name' => 'Nombre ajeno', 'price' => '0.01']]);
        $line += ['unit_price' => '0.01', 'name' => 'Nombre falso'];

        $this->charge([$line], [
            'payment_method' => 'efectivo',
            'total' => '0.04',
            'cash_received' => '1.01', // 1.01 es el efectivo que declaró el cajero.
            'cash_change' => '999.99',
        ])->assertOk()->assertJson(['total' => '0.90', 'cash_received' => '1.01', 'cash_change' => '0.11']);

        $this->assertDatabaseHas('orders', ['total' => '0.90', 'cash_received' => '1.01', 'cash_change' => '0.11']);
        $line = OrderItem::sole();
        $this->assertSame('Agua', $line->product_name);
        $this->assertSame(0.10, $line->unit_price);
        $this->assertSame([['id' => $extra->id, 'name' => $extra->name, 'price' => '0.20']], $line->extras);

        $this->get(route('pos.ticket', ['order' => $line->order_id, 'received' => 999, 'change' => 888]))
            ->assertOk()->assertSee('$1.01')->assertSee('$0.11')->assertDontSee('$999.00')->assertDontSee('$888.00');
    }

    public function test_cash_below_reconstructed_total_and_invalid_cash_do_not_partially_charge(): void
    {
        $product = $this->manualProduct();
        $customer = $this->customer(10);
        $payment = ['payment_method' => 'efectivo', 'customer_id' => $customer->id, 'total' => '0.01'];

        foreach (['8.14', '8.155', '-1', null] as $received) {
            $this->charge([$this->line($product)], $payment + ['cash_received' => $received])
                ->assertUnprocessable()->assertJsonValidationErrors('cash_received');
        }

        $this->assertNoSale();
        $this->assertSame(6, $product->fresh()->stock);
        $this->assertSame(10, $customer->fresh()->points);
    }

    public function test_vip_redemption_uses_configured_value_and_rounds_up(): void
    {
        $product = $this->manualProduct(6, '12.34');
        $customer = $this->customer(21);
        Setting::create(['key' => 'vip_point_value', 'value' => '0.60']);

        $this->charge([$this->line($product)], ['payment_method' => 'puntos', 'customer_id' => $customer->id, 'total' => '0.01'])
            ->assertOk()->assertJson(['points_used' => 21, 'points_earned' => 0, 'total' => '12.34', 'cash_change' => null]);
        $this->assertSame(0, $customer->fresh()->points);
        $this->assertSame(5, $product->fresh()->stock);
        $this->assertDatabaseHas('orders', ['payment_method' => 'puntos', 'points_used' => 21, 'points_earned' => 0]);
    }

    public function test_points_payment_requires_customer_and_sufficient_active_balance(): void
    {
        $product = $this->manualProduct();
        $customer = $this->customer(8);

        $this->charge([$this->line($product)], ['payment_method' => 'puntos'])
            ->assertUnprocessable()->assertJsonValidationErrors('customer_id');
        $this->charge([$this->line($product)], ['payment_method' => 'puntos', 'customer_id' => $customer->id])
            ->assertUnprocessable()->assertJsonPath('message', 'Saldo de puntos insuficiente. Se requieren 9 puntos.');
        $customer->forceFill(['active' => false, 'points' => 100])->save();
        $this->charge([$this->line($product)], ['customer_id' => $customer->id])
            ->assertUnprocessable()->assertJsonValidationErrors('customer_id');

        $this->assertNoSale();
        $this->assertSame(6, $product->fresh()->stock);
        $this->assertSame(100, $customer->fresh()->points);
    }

    public function test_vip_earnings_round_down_without_changed_redemption_rules(): void
    {
        $product = $this->manualProduct(6, '12.74');
        $customer = $this->customer(1);
        Setting::create(['key' => 'vip_money_for_point', 'value' => '4.25']);

        $this->charge([$this->line($product)], ['customer_id' => $customer->id])
            ->assertOk()->assertJson(['points_earned' => 2, 'points_used' => 0]);
        $this->assertSame(3, $customer->fresh()->points);
    }

    public function test_disabled_register_rejects_charge_without_mutation(): void
    {
        CashRegister::query()->update(['status' => 'cerrada']);
        $product = $this->manualProduct();

        $this->charge([$this->line($product)])->assertUnprocessable()->assertJsonValidationErrors('payment_method');
        $this->assertSame(6, $product->fresh()->stock);
        $this->assertNoSale();
    }

    public function test_persistence_failure_rolls_back_vip_stock_lines_snapshots_and_movements(): void
    {
        Exceptions::fake();
        $product = $this->manualProduct();
        $coffee = $this->ingredient('Café', 30);
        $milk = $this->ingredient('Leche', 30, 'ml');
        $extra = $this->extra($product, [$coffee->id => 10, $milk->id => 10]);
        $customer = $this->customer();
        // Fallar al guardar el segundo movimiento, después de los descuentos y las líneas.
        DB::unprepared('CREATE TEMP TRIGGER pos_test_fail BEFORE INSERT ON inventory_movements
            WHEN NEW.ingredient_id = '.(int) $milk->id." BEGIN SELECT RAISE(ABORT, 'pos_test_persistence'); END");

        $this->charge([$this->line($product, 1, [['id' => $extra->id]])], [
            'payment_method' => 'puntos', 'customer_id' => $customer->id,
        ])->assertStatus(500)->assertJsonPath('success', false)
            ->assertDontSee('pos_test_persistence')->assertDontSee('SQLSTATE');
        Exceptions::assertReported(QueryException::class);

        $this->assertNoSale();
        $this->assertSame(6, $product->fresh()->stock);
        $this->assertSame(30, $coffee->fresh()->current_quantity);
        $this->assertSame(30, $milk->fresh()->current_quantity);
        $this->assertSame(30, $customer->fresh()->points);
    }

    public function test_ticket_keeps_historical_names_prices_and_consumption_after_catalog_edits(): void
    {
        $milk = $this->ingredient('Leche', 100, 'ml');
        $product = $this->recipeProduct('Latte original', [$milk->id => 18], '12.25');
        $extra = $this->extra($product, [$milk->id => 5], '1.50');

        $this->charge([$this->line($product, 2, [['id' => $extra->id]])])->assertOk()->assertJsonPath('total', '27.50');
        $order = Order::sole();
        $line = OrderItem::sole();

        $product->update(['name' => 'Producto editado', 'price' => 30]);
        $product->ingredients()->updateExistingPivot($milk->id, ['quantity' => 99]);
        $milk->update(['name' => 'Ingrediente editado', 'unit' => 'l']);
        $product->extras()->detach($extra->id);
        $extra->delete();

        $this->assertSame('Latte original', $line->product_name);
        $this->assertSame('13.75', $line->sold_unit_total);
        $this->assertSame([['id' => $extra->id, 'name' => 'Adicional', 'price' => '1.50']], $line->extras);
        $this->assertDatabaseHas('order_item_consumptions', ['order_item_id' => $line->id, 'ingredient_id' => $milk->id, 'ingredient_name' => 'Leche', 'unit' => 'ml', 'quantity' => 36, 'extra_id' => null]);
        $this->assertDatabaseHas('order_item_consumptions', ['order_item_id' => $line->id, 'ingredient_id' => $milk->id, 'ingredient_name' => 'Leche', 'unit' => 'ml', 'quantity' => 10, 'extra_id' => $extra->id]);
        $this->assertSame(1, InventoryMovement::count());
        $this->get(route('pos.ticket', ['order' => $order, 'reprint' => 1]))
            ->assertOk()->assertSee('Latte original')->assertSee('Adicional')->assertSee('$27.50')->assertDontSee('Producto editado');
    }

    private function charge(array $items, array $payment = []): TestResponse
    {
        return $this->postJson(route('pos.store'), $payment + ['payment_method' => 'tarjeta', 'items' => $items]);
    }
}

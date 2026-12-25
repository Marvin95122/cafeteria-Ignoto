<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Ingredient;
use App\Models\Product;
use App\Models\User;
use App\Support\Decimal;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class IndividualStockMinimumTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->actingAs(User::factory()->create(['role' => 'gerente', 'active' => true]));
    }

    public function test_ingredient_threshold_uses_the_selected_unit_and_can_be_edited(): void
    {
        $this->post(route('ingredients.store'), [
            'name' => 'Café',
            'unit' => 'kg',
            'current_quantity' => '2.50',
            'minimum_stock' => '0.75',
        ])->assertRedirectToRoute('ingredients.index');

        $ingredient = Ingredient::sole();
        $this->assertSame('g', $ingredient->unit);
        $this->assertSame('2500', Decimal::compact($ingredient->current_quantity));
        $this->assertSame('750', Decimal::compact($ingredient->minimum_stock));
        $this->assertFalse($ingredient->isLowStock());
        $this->assertSame('2.5 kg', $ingredient->full_quantity);
        $this->assertSame('750 g', $ingredient->full_minimum_stock);

        $this->put(route('ingredients.update', $ingredient), [
            'name' => 'Café',
            'unit' => 'g',
            'current_quantity' => '2500',
            'unit_before' => 'g',
            'quantity_before' => '2500.00000000',
            'minimum_stock' => '2500',
            'active' => '1',
        ])->assertRedirectToRoute('ingredients.index');

        $this->assertTrue($ingredient->fresh()->isLowStock());
        $this->assertSame('2500', Decimal::compact($ingredient->fresh()->current_quantity));

        $this->get(route('ingredients.edit', $ingredient))->assertOk()
            ->assertSee('name="current_quantity"', false)->assertSee('value="2500"', false);
    }

    public function test_ingredient_summary_and_filters_use_the_individual_threshold(): void
    {
        $normal = Ingredient::create(['name' => 'Vasos', 'unit' => 'pza', 'current_quantity' => '50', 'minimum_stock' => '20', 'active' => true]);
        $low = Ingredient::create(['name' => 'Tapas', 'unit' => 'pza', 'current_quantity' => '50', 'minimum_stock' => '50', 'active' => true]);
        $empty = Ingredient::create(['name' => 'Leche', 'unit' => 'ml', 'current_quantity' => '0', 'minimum_stock' => '0', 'active' => true]);
        $inactive = Ingredient::create(['name' => 'Prueba inactiva', 'unit' => 'g', 'current_quantity' => '0', 'minimum_stock' => '500', 'active' => false]);

        $this->assertFalse($normal->isLowStock());
        $this->assertTrue($low->isLowStock());
        $this->assertTrue($empty->isLowStock());
        $this->assertFalse($inactive->isLowStock());

        $this->get(route('ingredients.index', ['status' => 'low']))->assertOk()
            ->assertViewHas('lowStockIngredients', 2)
            ->assertViewHas('ingredients', fn ($items) => $items->pluck('id')->sort()->values()->all() === [$low->id, $empty->id]);

        $this->get(route('ingredients.index', ['status' => 'normal']))->assertOk()
            ->assertViewHas('ingredients', fn ($items) => $items->pluck('id')->all() === [$normal->id]);
        $this->get(route('ingredients.index', ['status' => 'inactive']))->assertOk()
            ->assertViewHas('ingredients', fn ($items) => $items->pluck('id')->all() === [$inactive->id]);
        $this->get(route('ingredients.index', ['status' => 'low', 'search' => 'Tapas']))->assertOk()
            ->assertViewHas('ingredients', fn ($items) => $items->pluck('id')->all() === [$low->id]);
    }

    public function test_threshold_validation_rejects_invalid_values(): void
    {
        foreach (['-1', '1.234', '1000000'] as $invalid) {
            $this->postJson(route('ingredients.store'), [
                'name' => 'Insumo',
                'unit' => 'kg',
                'current_quantity' => '1',
                'minimum_stock' => $invalid,
            ])->assertUnprocessable()->assertJsonValidationErrors('minimum_stock');
        }
        $this->assertDatabaseCount('ingredients', 0);

        $category = Category::create(['name' => 'Postres', 'active' => true]);
        foreach (['-1', '1.5', '2147483648'] as $invalid) {
            $this->postJson(route('products.store'), [
                'name' => 'Postre',
                'category_id' => $category->id,
                'price' => '20.00',
                'stock' => '6',
                'minimum_stock' => $invalid,
                'active' => '1',
            ])->assertUnprocessable()->assertJsonValidationErrors('minimum_stock');
        }
        $this->assertDatabaseCount('products', 0);
    }

    public function test_product_threshold_supports_manual_and_recipe_stock(): void
    {
        $category = Category::create(['name' => 'Bebidas', 'active' => true]);
        $ingredient = Ingredient::create(['name' => 'Café', 'unit' => 'g', 'current_quantity' => '100', 'minimum_stock' => '10', 'active' => true]);
        $form = [
            'name' => 'Americano',
            'category_id' => $category->id,
            'price' => '35.00',
            'stock' => '6',
            'minimum_stock' => '7',
            'use_dynamic_stock' => '0',
            'active' => '1',
        ];

        $this->post(route('products.store'), $form)->assertRedirectToRoute('products.index');
        $product = Product::sole();
        $this->assertTrue($product->isLowStock());
        $this->assertSame(6, $product->calculated_stock);

        $this->put(route('products.update', $product), array_replace($form, [
            'use_dynamic_stock' => '1',
            'ingredients' => [['id' => $ingredient->id, 'quantity' => '10']],
        ]))->assertRedirectToRoute('products.index');

        $product = $product->fresh();
        $this->assertSame(10, $product->calculated_stock);
        $this->assertFalse($product->isLowStock());
        $this->assertDatabaseHas('products', ['id' => $product->id, 'minimum_stock' => 7]);
    }

    public function test_quantity_formatting_preserves_significant_decimals(): void
    {
        foreach ([
            ['pza', '50.00000000', '50 pza'],
            ['g', '0.00000000', '0 g'],
            ['g', '125.50000000', '125.5 g'],
            ['g', '10000.00000000', '10 kg'],
            ['ml', '1500.00000000', '1.5 L'],
            ['g', '1000.00000001', '1.00000000001 kg'],
        ] as [$unit, $quantity, $expected]) {
            $ingredient = new Ingredient(['unit' => $unit, 'current_quantity' => $quantity]);
            $this->assertSame($expected, $ingredient->full_quantity);
        }
    }
}

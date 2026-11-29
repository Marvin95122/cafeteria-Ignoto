<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Extra;
use App\Models\Ingredient;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ProductInventoryTest extends TestCase
{
    use RefreshDatabase;

    private array $form;

    protected function setUp(): void
    {
        parent::setUp();

        $manager = User::factory()->create(['role' => 'gerente', 'active' => true]);
        $this->actingAs($manager);
        $this->form = [
            'name' => 'Producto de prueba',
            'price' => '12.15',
            'category_id' => Category::create(['name' => 'Prueba', 'active' => true])->id,
            'use_dynamic_stock' => '0',
            'stock' => '6',
            'active' => '1',
        ];
    }

    public function test_manual_product_keeps_six_units_from_the_form(): void
    {
        $this->post(route('products.store'), $this->form)->assertRedirectToRoute('products.index');
        $product = Product::sole();

        $this->assertDatabaseHas('products', ['id' => $product->id, 'stock' => 6, 'use_dynamic_stock' => false]);
        $this->assertSame(6, $product->calculated_stock);
        $this->assertDatabaseCount('ingredient_product', 0);
    }

    public function test_recipe_product_is_created_with_two_ingredients_and_an_extra(): void
    {
        [$milk, $coffee] = $this->ingredients();
        $form = $this->recipeForm($milk, $coffee);
        $form['extras'] = [['name' => 'Leche adicional', 'price' => '2.40', 'ingredient_id' => $milk->id, 'ingredient_qty' => '10.50']];

        $this->post(route('products.store'), $form)->assertRedirectToRoute('products.index');
        $product = Product::sole();
        $extra = Extra::sole();

        $this->assertTrue((bool) $product->use_dynamic_stock);
        $this->assertSame(4, $product->calculated_stock);
        $this->assertSame(4, $product->stock);
        $this->assertDatabaseCount('ingredient_product', 2);
        $this->assertDatabaseHas('ingredient_product', ['product_id' => $product->id, 'ingredient_id' => $coffee->id, 'quantity' => '15.25']);
        $this->assertDatabaseHas('extra_product', ['product_id' => $product->id, 'extra_id' => $extra->id, 'price' => '2.40', 'active' => true]);
        $this->assertDatabaseHas('extra_ingredient', ['extra_id' => $extra->id, 'ingredient_id' => $milk->id, 'quantity' => '10.50']);
    }

    public function test_edit_switches_both_inventory_modes_and_cleans_the_recipe(): void
    {
        [$milk, $coffee] = $this->ingredients();
        $this->post(route('products.store'), $this->form)->assertRedirectToRoute('products.index');
        $product = Product::sole();
        $route = route('products.update', $product);

        $this->put($route, $this->recipeForm($milk, $coffee))->assertRedirectToRoute('products.index');
        $this->assertDatabaseHas('products', ['id' => $product->id, 'stock' => 4, 'use_dynamic_stock' => true]);
        $this->assertDatabaseCount('ingredient_product', 2);

        $this->put($route, array_replace($this->recipeForm($milk, $coffee), ['use_dynamic_stock' => '0', 'stock' => '6']))
            ->assertRedirectToRoute('products.index');
        $this->assertDatabaseHas('products', ['id' => $product->id, 'stock' => 6, 'use_dynamic_stock' => false]);
        $this->assertDatabaseCount('ingredient_product', 0);
    }

    #[DataProvider('invalidManualStock')]
    public function test_invalid_manual_stock_is_rejected(string $value): void
    {
        $this->postJson(route('products.store'), array_replace($this->form, ['stock' => $value]))
            ->assertUnprocessable()->assertJsonValidationErrors('stock');

        $this->assertDatabaseCount('products', 0);
    }

    public static function invalidManualStock(): array
    {
        return ['negativo' => ['-1'], 'decimal' => ['2.25'], 'vacío' => ['']];
    }

    public function test_invalid_duplicate_and_inactive_recipe_ingredients_are_rejected(): void
    {
        [$milk, $coffee] = $this->ingredients();
        $form = $this->recipeForm($milk, $coffee);
        $route = route('products.store');

        $this->postJson($route, array_replace($form, ['ingredients' => []]))
            ->assertUnprocessable()->assertJsonValidationErrors('ingredients');
        $this->postJson($route, array_replace($form, ['ingredients' => [
            ['id' => $milk->id, 'quantity' => 0],
            ['id' => $milk->id, 'quantity' => 1],
        ]]))->assertUnprocessable()->assertJsonValidationErrors(['ingredients.0.quantity', 'ingredients.1.id']);
        $coffee->update(['active' => false]);
        $this->postJson($route, $form)->assertUnprocessable()->assertJsonValidationErrors('ingredients.1.id');
        $this->assertDatabaseCount('products', 0);
        $this->assertDatabaseCount('ingredient_product', 0);
    }

    public function test_extra_ingredient_and_quantity_are_required_together(): void
    {
        [$milk] = $this->ingredients();
        $this->postJson(route('products.store'), $this->form + [
            'extras' => [['name' => 'Extra', 'price' => 1, 'ingredient_id' => $milk->id]],
        ])->assertUnprocessable()->assertJsonValidationErrors('extras.0.ingredient_qty');
        $this->postJson(route('products.store'), $this->form + [
            'extras' => [['name' => 'Extra', 'price' => 1, 'ingredient_qty' => 2]],
        ])->assertUnprocessable()->assertJsonValidationErrors('extras.0.ingredient_id');

        $this->assertDatabaseCount('products', 0);
        $this->assertDatabaseCount('extras', 0);
    }

    public function test_foreign_extra_rolls_back_product_image_and_recipe(): void
    {
        [$milk, $coffee] = $this->ingredients();
        Storage::fake('public');
        Storage::disk('public')->put('products/original.png', 'old photo');
        $first = Product::create($this->form + ['image' => 'products/original.png']);
        $other = Product::create(array_replace($this->form, ['name' => 'Otro producto']));
        $extra = Extra::create(['name' => 'Otro extra', 'price' => '5', 'active' => true]);
        $other->extras()->attach($extra, ['price' => 6, 'active' => true]);

        $form = $this->recipeForm($milk, $coffee) + [
            'image' => UploadedFile::fake()->create('nueva.jpg', 10, 'image/jpeg'),
            'extras' => [$extra->id => ['name' => 'Cambio ajeno', 'price' => 1]],
        ];
        $form['name'] = 'Cambio fallido';
        $this->putJson(route('products.update', $first), $form)
            ->assertUnprocessable()->assertJsonValidationErrors('extras');

        $this->assertDatabaseHas('products', ['id' => $first->id, 'name' => $this->form['name'], 'stock' => 6, 'use_dynamic_stock' => false]);
        $this->assertDatabaseHas('extras', ['id' => $extra->id, 'name' => 'Otro extra', 'price' => 5]);
        $this->assertDatabaseCount('ingredient_product', 0);
        $this->assertSame(['products/original.png'], Storage::disk('public')->allFiles('products'));
    }

    public function test_edit_preserves_shared_extra_price_status_and_other_ingredients(): void
    {
        [$milk, $coffee] = $this->ingredients();
        $product = Product::create($this->form);
        $other = Product::create(array_replace($this->form, ['name' => 'Otro producto']));
        $extra = Extra::create(['name' => 'Extra compartido', 'price' => 8, 'active' => true]);
        $product->extras()->attach($extra, ['price' => 2, 'active' => true]);
        $other->extras()->attach($extra, ['price' => 4, 'active' => true]);
        $extra->ingredients()->attach($milk, ['quantity' => 15]);
        $extra->ingredients()->attach($coffee, ['quantity' => 2]);

        $this->put(route('products.update', $product), $this->form + [
            'extras' => [$extra->id => ['name' => $extra->name, 'price' => '2.25', 'ingredient_id' => $milk->id, 'ingredient_qty' => '10.50']],
        ])->assertRedirectToRoute('products.index');

        $this->assertDatabaseHas('extra_product', ['product_id' => $product->id, 'extra_id' => $extra->id, 'price' => '2.25', 'active' => false]);
        $this->assertDatabaseHas('extra_product', ['product_id' => $other->id, 'extra_id' => $extra->id, 'price' => 4, 'active' => true]);
        $this->assertDatabaseHas('extra_ingredient', ['extra_id' => $extra->id, 'ingredient_id' => $milk->id, 'quantity' => '10.50']);
        $this->assertDatabaseHas('extra_ingredient', ['extra_id' => $extra->id, 'ingredient_id' => $coffee->id, 'quantity' => 2]);
        $this->assertTrue((bool) $extra->fresh()->active);
    }

    public function test_stale_manual_stock_form_cannot_restore_sold_units(): void
    {
        $product = Product::create($this->form);
        $stale = $this->form + ['stock_before' => '6'];
        $product->decrement('stock');

        $this->put(route('products.update', $product), array_replace($stale, ['price' => '12.65']))
            ->assertRedirectToRoute('products.index');
        $this->assertDatabaseHas('products', ['id' => $product->id, 'stock' => 5, 'price' => '12.65']);

        $this->putJson(route('products.update', $product), array_replace($stale, ['stock' => '12']))
            ->assertUnprocessable()->assertJsonValidationErrors('stock');
        $this->assertSame(5, $product->fresh()->stock);
    }

    public function test_ingredient_conversion_and_stale_edit_preserve_actual_balance(): void
    {
        $this->post(route('ingredients.store'), ['name' => 'Insumo de prueba', 'unit' => 'l', 'current_quantity' => '0.45'])
            ->assertRedirectToRoute('ingredients.index');
        $ingredient = Ingredient::sole();
        $this->assertDatabaseHas('ingredients', ['id' => $ingredient->id, 'unit' => 'ml', 'current_quantity' => '450.00']);
        $ingredient->update(['current_quantity' => '440.25']);
        $stale = ['name' => 'Insumo renombrado', 'unit' => 'ml', 'current_quantity' => '450', 'quantity_before' => '450', 'unit_before' => 'ml', 'active' => '1'];

        $this->put(route('ingredients.update', $ingredient), $stale)->assertRedirectToRoute('ingredients.index');
        $this->assertDatabaseHas('ingredients', ['id' => $ingredient->id, 'name' => 'Insumo renombrado', 'current_quantity' => '440.25']);
        $this->putJson(route('ingredients.update', $ingredient), array_replace($stale, ['current_quantity' => '500']))
            ->assertUnprocessable()->assertJsonValidationErrors('current_quantity');
        $this->assertDatabaseHas('ingredients', ['id' => $ingredient->id, 'current_quantity' => '440.25']);
    }

    private function ingredients(): array
    {
        return [
            Ingredient::create(['name' => 'Leche', 'unit' => 'ml', 'current_quantity' => 200, 'active' => true]),
            Ingredient::create(['name' => 'Café', 'unit' => 'g', 'current_quantity' => 65, 'active' => true]),
        ];
    }

    private function recipeForm(Ingredient $milk, Ingredient $coffee): array
    {
        return array_replace($this->form, ['use_dynamic_stock' => '1', 'ingredients' => [
            ['id' => $milk->id, 'quantity' => 50],
            ['id' => $coffee->id, 'quantity' => '15.25'],
        ]]);
    }
}

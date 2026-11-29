<?php

namespace Tests\Support;

use App\Models\CashRegister;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Extra;
use App\Models\Ingredient;
use App\Models\Product;
use App\Models\User;

trait CreatesSaleFixtures
{
    private User $employee;
    private Category $category;

    private function createSaleFixtures(): void
    {
        $this->employee = User::factory()->create(['role' => 'empleado', 'active' => true]);
        $this->category = Category::create(['name' => 'Catálogo de prueba', 'active' => true]);
        CashRegister::create([
            'user_id' => $this->employee->id,
            'opening_amount' => 0,
            'status' => 'abierta',
            'opened_at' => now(),
        ]);
    }

    private function manualProduct(int $stock = 6, string $price = '8.15', string $name = 'Agua'): Product
    {
        return Product::create([
            'name' => $name,
            'category_id' => $this->category->id,
            'price' => $price,
            'stock' => $stock,
            'use_dynamic_stock' => false,
            'active' => true,
        ]);
    }

    private function recipeProduct(string $name, array $recipe, string $price = '10.00'): Product
    {
        $product = $this->manualProduct(0, $price, $name);
        $product->update(['use_dynamic_stock' => true]);
        foreach ($recipe as $id => $amount) {
            $product->ingredients()->attach($id, ['quantity' => $amount]);
        }

        return $product;
    }

    private function ingredient(string $name, string|int $amount, string $unit = 'g'): Ingredient
    {
        return Ingredient::create(['name' => $name, 'current_quantity' => $amount, 'unit' => $unit, 'active' => true]);
    }

    private function extra(Product $product, array $recipe = [], string $price = '0.20'): Extra
    {
        $extra = Extra::create(['name' => 'Adicional', 'price' => '8.00', 'active' => true]);
        $product->extras()->attach($extra, ['price' => $price, 'active' => true]);

        foreach ($recipe as $id => $amount) {
            $extra->ingredients()->attach($id, ['quantity' => $amount]);
        }

        return $extra;
    }

    private function customer(int $points = 30): Customer
    {
        $customer = new Customer([
            'name' => 'VIP de prueba',
            'phone' => '0000000000',
            'active' => true,
        ]);
        $customer->forceFill(['points' => $points, 'points_opening_balance' => $points, 'points_opening_at' => now(), 'points_version' => 0])->save();
        $head = \App\Support\VipLedgerIntegrity::read($customer->getAttributes());
        $customer->forceFill(['points_ledger_head' => \App\Support\VipLedgerIntegrity::seal($head, 0)])->save();

        return $customer->refresh();
    }

    private function line(Product $product, mixed $quantity = 1, array $extras = []): array
    {
        return ['product_id' => $product->id, 'quantity' => $quantity, 'extras' => $extras];
    }

    private function assertNoSale(): void
    {
        $this->assertDatabaseCount('orders', 0);
        $this->assertDatabaseCount('order_items', 0);
        $this->assertDatabaseCount('order_item_consumptions', 0);
        $this->assertDatabaseCount('inventory_movements', 0);
    }
}

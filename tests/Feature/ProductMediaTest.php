<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Support\CreatesSaleFixtures;
use Tests\TestCase;

class ProductMediaTest extends TestCase
{
    use CreatesSaleFixtures, RefreshDatabase;

    public function test_photos_survive_edits_and_are_visible_without_a_public_link(): void
    {
        $this->createSaleFixtures();
        $disk = Storage::fake('public');
        $this->actingAs(User::factory()->create(['role' => 'admin', 'active' => true]));
        $data = ['category_id' => $this->category->id, 'name' => 'Latte', 'price' => '40.50', 'stock' => 4, 'active' => 1];
        $this->post(route('products.store'), $data + ['image' => UploadedFile::fake()->image('uno.jpg')])->assertSessionHasNoErrors();
        $product = Product::sole();
        $first = $product->image;
        $this->get(route('products.edit', $product))->assertOk()->assertSee($product->imageUrl());
        $this->put(route('products.update', $product), $data)->assertSessionHasNoErrors();
        $this->assertSame($first, $product->refresh()->image);
        $this->put(route('products.update', $product), $data + ['image' => UploadedFile::fake()->image('dos.png')])->assertSessionHasNoErrors();
        $this->assertNotSame($first, $product->refresh()->image);
        $disk->assertExists([$first, $product->image]);
        $this->get(route('products.index'))->assertOk()->assertSee($product->imageUrl());
        $this->actingAs($this->employee);
        $this->get(route('pos.index'))->assertOk()->assertSee($product->imageUrl())->assertSee('data-price="4050"', false)
            ->assertSeeInOrder(['Orden predeterminado', 'Precio: menor a mayor', 'Precio: mayor a menor']);
        $response = $this->get($product->imageUrl())->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->assertSame($disk->get($product->image), $response->streamedContent());
    }

    public function test_rejected_product_update_leaves_the_prior_photo_intact(): void
    {
        $this->createSaleFixtures();
        $disk = Storage::fake('public');
        $this->actingAs(User::factory()->create(['role' => 'gerente', 'active' => true]));
        $product = $this->manualProduct();
        $path = UploadedFile::fake()->image('original.jpg')->store('products', 'public');
        $product->update(['image' => $path]);
        $this->put(route('products.update', $product), [
            'image' => UploadedFile::fake()->image('segunda.jpg'), 'price' => '-1',
        ])->assertSessionHasErrors('price');
        $this->assertSame($path, $product->refresh()->image);
        $this->assertSame([$path], $disk->allFiles('products'));
    }

    public function test_legacy_paths_are_scoped_to_product_images(): void
    {
        $this->createSaleFixtures();
        $this->actingAs($this->employee);
        $product = $this->manualProduct();
        $product->image = '/storage/products/latte.png';
        $this->assertSame('products/latte.png', $product->imagePath());
        $product->update(['image' => 'products/../private.png']);
        $this->assertNull($product->imageUrl());
        $this->get(route('products.image', $product))->assertNotFound();
        $product->update(['image' => 'products/nota.png']);
        Storage::fake('public')->put($product->image, 'texto');
        $this->get(route('products.image', $product))->assertNotFound();
    }
}

<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Extra;
use App\Models\Ingredient;
use App\Models\Product;
use App\Support\Decimal;
use App\Support\InventoryTransaction;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

class ProductController extends Controller
{
    public function index(Request $request)
    {
        $query = Product::with(['category', 'ingredients', 'extras'])->latest();

        if ($request->filled('search')) {
            $query->whereLike('name', '%' . $request->search . '%');
        }

        if ($request->filled('category_id')) {
            $query->where('category_id', $request->category_id);
        }

        if ($request->filled('status')) {
            if ($request->status === 'active') {
                $query->where('active', true);
            }

            if ($request->status === 'inactive') {
                $query->where('active', false);
            }
        }

        if ($request->filled('stock_type')) {
            if ($request->stock_type === 'manual') {
                $query->where('use_dynamic_stock', false);
            }

            if ($request->stock_type === 'dynamic') {
                $query->where('use_dynamic_stock', true);
            }
        }

        $products = $query->paginate(12)->withQueryString();

        $categories = Category::where('active', true)
            ->orderBy('name')
            ->get();

        return view('products.index', compact('products', 'categories'));
    }

    public function image(Product $product)
    {
        $path = $product->imagePath();
        $disk = Storage::disk('public');
        abort_unless($path && $disk->exists($path), 404);
        $mime = mime_content_type($disk->path($path));
        abort_unless(in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true), 404);

        return $disk->response($path, null, [
            'Content-Type' => $mime,
            'Cache-Control' => 'private, no-cache',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function create()
    {
        $categories = Category::where('active', true)->get();
        $ingredients = Ingredient::where('active', true)->orderBy('name')->get();
        return view('products.create', compact('categories', 'ingredients'));
    }

    public function store(Request $request)
    {
        $this->saveProduct($request);

        return redirect()->route('products.index')->with('success', 'Producto creado correctamente.');
    }

    public function edit(Product $product)
    {
        $categories = Category::where('active', true)->get();
        $ingredients = Ingredient::where('active', true)->orderBy('name')->get();
        $product->load(['extras.ingredients', 'ingredients']);

        return view('products.edit', compact('product', 'categories', 'ingredients'));
    }

    public function update(Request $request, Product $product)
    {
        $this->saveProduct($request, $product->id);

        return redirect()->route('products.index')->with('success', 'Producto y extras actualizados correctamente.');
    }

    private function saveProduct(Request $request, ?int $productId = null): void
    {
        $request->validate(['image' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:5120']);
        $image = $request->file('image')?->store('products', 'public');

        if ($image === false) {
            throw ValidationException::withMessages(['image' => 'No se pudo guardar la fotografía.']);
        }

        try {
            InventoryTransaction::run(function () use ($request, $productId, $image) {
                $product = $productId ? Product::lockForUpdate()->findOrFail($productId) : new Product();
                $dynamic = $request->boolean('use_dynamic_stock');
                $data = $this->validateProduct($request, $dynamic);
                $previousImage = $product->image;

                $product->fill([
                    'name' => $data['name'],
                    'category_id' => $data['category_id'],
                    'price' => $data['price'],
                    'stock' => $dynamic ? 0 : $this->manualStock($product, $data),
                    'minimum_stock' => $data['minimum_stock'] ?? $product->minimum_stock ?? 5,
                    'active' => $request->boolean('active'),
                    'use_dynamic_stock' => $dynamic,
                    'image' => $image ?? $previousImage,
                ])->save();

                $recipe = [];
                if ($dynamic) {
                    foreach ($data['ingredients'] as $ingredient) {
                        $recipe[$ingredient['id']] = ['quantity' => $ingredient['quantity']];
                    }
                }

                // Permite sanear duplicados heredados sin modificar otros productos.
                $recipeIds = $product->ingredients()->allRelatedIds();
                if ($recipeIds->duplicates()->isNotEmpty()) {
                    $product->ingredients()->detach();
                }
                $product->ingredients()->sync($recipe);

                $existing = $productId ? $data['extras'] ?? [] : [];
                $new = $productId ? $data['new_extras'] ?? [] : $data['extras'] ?? [];
                $this->saveExtras($product, $existing, $new);

                if ($dynamic) {
                    $product->update(['stock' => $product->calculated_stock]);
                }
            });
        } catch (Throwable $exception) {
            if ($image) {
                Storage::disk('public')->delete($image);
            }

            throw $exception;
        }
    }

    private function validateProduct(Request $request, bool $dynamic): array
    {
        $activeIngredient = Rule::exists('ingredients', 'id')->where('active', true);
        $rules = [
            'name' => 'required|string|max:255',
            'category_id' => 'required|integer|exists:categories,id',
            'price' => ['required', Decimal::rule(max: Decimal::MAX_PRICE)],
            'active' => 'sometimes|boolean',
            'use_dynamic_stock' => 'sometimes|boolean',
            'minimum_stock' => 'sometimes|required|integer|min:0|max:'.Product::MAX_STOCK,
        ];

        if ($dynamic) {
            $rules += [
                'ingredients' => 'required|array|min:1',
                'ingredients.*' => 'required|array',
                'ingredients.*.id' => ['required', 'integer', 'distinct', $activeIngredient],
                'ingredients.*.quantity' => ['required', Decimal::rule(min: 1)],
            ];
        } else {
            $rules['stock'] = 'required|integer|min:0|max:'.Product::MAX_STOCK;
            $rules['stock_before'] = 'nullable|integer|min:0|max:'.Product::MAX_STOCK;
        }

        foreach (['extras', 'new_extras'] as $field) {
            $rules += [
                $field => 'nullable|array',
                "{$field}.*" => 'required|array',
                "{$field}.*.name" => 'required|string|max:255',
                "{$field}.*.price" => ['required', Decimal::rule(max: Decimal::MAX_PRICE)],
                "{$field}.*.active" => 'sometimes|boolean',
                "{$field}.*.ingredient_id" => ['nullable', "required_with:{$field}.*.ingredient_qty", 'integer', $activeIngredient],
                "{$field}.*.ingredient_qty" => ['nullable', "required_with:{$field}.*.ingredient_id", Decimal::rule(min: 1)],
            ];
        }

        return $request->validate($rules, [
            'stock.*' => 'Indica un stock manual entero y mayor o igual a cero.',
            'ingredients.required' => 'Agrega al menos un ingrediente activo para la receta.',
            'ingredients.*.id.distinct' => 'Cada ingrediente puede aparecer una sola vez por receta.',
            'ingredients.*.id.exists' => 'Selecciona ingredientes vigentes y activos.',
            'extras.*.ingredient_id.exists' => 'Selecciona un ingrediente activo para el extra.',
            'new_extras.*.ingredient_id.exists' => 'Selecciona un ingrediente activo para el extra.',
            'extras.*.ingredient_id.required_with' => 'Selecciona el ingrediente del extra o borra la cantidad.',
            'extras.*.ingredient_qty.required_with' => 'Captura la cantidad del ingrediente del extra.',
            'new_extras.*.ingredient_id.required_with' => 'Selecciona el ingrediente del extra o borra la cantidad.',
            'new_extras.*.ingredient_qty.required_with' => 'Captura la cantidad del ingrediente del extra.',
        ]);
    }

    private function manualStock(Product $product, array $data): int
    {
        $stock = (int) $data['stock'];
        if (! isset($data['stock_before']) || $product->use_dynamic_stock || $product->stock === null) {
            return $stock;
        }

        $before = (int) $data['stock_before'];
        if ($stock === $before) {
            return (int) $product->stock;
        }

        if ($before !== (int) $product->stock) {
            throw ValidationException::withMessages([
                'stock' => 'El stock cambió desde que abriste el producto. Vuelve a abrirlo antes de ajustar la cantidad.',
            ]);
        }

        return $stock;
    }

    private function saveExtras(Product $product, array $existing, array $new): void
    {
        $attached = $product->extras()->with('ingredients')->get();
        $byId = $attached->keyBy('id');

        foreach ($existing as $id => $data) {
            $extra = $byId->get($id);
            if (! $extra) {
                throw ValidationException::withMessages(['extras' => 'Uno de los extras no pertenece a este producto.']);
            }

            $active = (bool) ($data['active'] ?? false);
            $changes = ['price' => $data['price'], 'active' => $active];
            if ($attached->where('id', $id)->count() > 1) {
                $product->extras()->detach($id);
                $product->extras()->attach($id, $changes);
            } else {
                $product->extras()->updateExistingPivot($id, $changes);
            }

            $extra->name = $data['name'];
            if (! $extra->products()->where('products.id', '!=', $product->id)->exists()) {
                $extra->fill($changes);
            }
            $extra->save();

            $this->updateExtraIngredient($extra, $data);
        }

        foreach ($byId->except(array_keys($existing)) as $extra) {
            $product->extras()->updateExistingPivot($extra->id, ['active' => false]);
            if (! $extra->products()->where('products.id', '!=', $product->id)->exists()) {
                $extra->update(['active' => false]);
            }
        }

        foreach ($new as $data) {
            $extra = Extra::create(['name' => $data['name'], 'price' => $data['price'], 'active' => true]);
            $product->extras()->attach($extra->id, ['price' => $data['price'], 'active' => true]);
            $this->updateExtraIngredient($extra, $data);
        }
    }

    private function updateExtraIngredient(Extra $extra, array $data): void
    {
        if (! array_key_exists('ingredient_id', $data) && ! array_key_exists('ingredient_qty', $data)) {
            return;
        }

        $ingredientId = $data['ingredient_id'] ?? null;
        $recipe = $extra->ingredients->skip(1)->mapWithKeys(
            fn (Ingredient $ingredient) => [$ingredient->id => ['quantity' => $ingredient->pivot->quantity]]
        )->all();

        if ($ingredientId !== null) {
            if (isset($recipe[$ingredientId])) {
                throw ValidationException::withMessages(['extras' => 'Ese ingrediente ya forma parte del extra.']);
            }
            $recipe[$ingredientId] = ['quantity' => $data['ingredient_qty']];
        }

        if ($extra->ingredients->pluck('id')->duplicates()->isNotEmpty()) {
            $extra->ingredients()->detach();
        }

        $extra->ingredients()->sync($recipe);
    }

    public function destroy(Product $product)
    {
        $product->update([
            'active' => false,
        ]);

        return redirect()
            ->route('products.index')
            ->with('success', 'Producto desactivado correctamente.');
    }

    public function forceDelete(Product $product)
    {
        $deleted = InventoryTransaction::run(function () use ($product) {
            $product = Product::lockForUpdate()->findOrFail($product->id);
            if ($product->orderItems()->exists()) {
                return null;
            }

            $extras = $product->extras()->get();
            $product->delete();

            foreach ($extras as $extra) {
                if (! $extra->products()->exists()) {
                    $extra->delete();
                }
            }

            return $product;
        });

        if ($deleted === null) {
            return redirect()->route('products.index')
                ->with('error', 'No puedes eliminar un producto que figura en un ticket. Puedes mantenerlo desactivado.');
        }

        return redirect()->route('products.index')
            ->with('success', 'Producto eliminado definitivamente porque no tenía historial de ventas.');
    }
}

<?php

namespace App\Http\Controllers;

use App\Models\Ingredient;
use App\Models\Product;
use App\Support\Decimal;
use App\Support\InventoryTransaction;
use Brick\Math\BigDecimal;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class IngredientController extends Controller
{
    public function index(Request $request)
    {
        $query = Ingredient::withCount(['products', 'inventoryMovements'])
            ->latest();

        if ($request->filled('search')) {
            $query->whereLike('name', '%' . $request->search . '%');
        }

        if ($request->filled('status')) {
            if ($request->status === 'active') {
                $query->where('active', true);
            }

            if ($request->status === 'inactive') {
                $query->where('active', false);
            }

            if ($request->status === 'low') {
                $query->lowStock();
            }

            if ($request->status === 'normal') {
                $query->where('active', true)->whereColumn('current_quantity', '>', 'minimum_stock');
            }
        }

        $ingredients = $query->paginate(10)->withQueryString();

        $totalIngredients = Ingredient::count();
        $activeIngredients = Ingredient::where('active', true)->count();
        $inactiveIngredients = Ingredient::where('active', false)->count();
        $lowStockIngredients = Ingredient::lowStock()->count();

        return view('ingredients.index', compact(
            'ingredients',
            'totalIngredients',
            'activeIngredients',
            'inactiveIngredients',
            'lowStockIngredients'
        ));
    }

    public function create()
    {
        return view('ingredients.create');
    }

    public function store(Request $request)
    {
        $data = $this->ingredientData($request);
        Ingredient::create($data + ['minimum_stock' => Ingredient::defaultMinimumStock($data['unit'])]);

        return redirect()->route('ingredients.index')
            ->with('success', 'Ingrediente registrado correctamente (Convertido a unidad base).');
    }

    public function edit(Ingredient $ingredient)
    {
        return view('ingredients.edit', compact('ingredient'));
    }

    public function update(Request $request, Ingredient $ingredient)
    {
        $data = $this->ingredientData($request);
        $original = $request->validate([
            'quantity_before' => 'nullable|numeric|min:0',
            'unit_before' => 'nullable|in:g,ml,kg,l,pza',
        ]);

        InventoryTransaction::run(function () use ($ingredient, $data, $request, $original) {
            $ingredient = Ingredient::lockForUpdate()->findOrFail($ingredient->id);
            if (isset($original['quantity_before'], $original['unit_before'])) {
                $before = BigDecimal::of((string) $original['quantity_before']);
                $unchanged = $original['unit_before'] === $request->input('unit')
                    && $before->isEqualTo((string) $request->input('current_quantity'));

                if ($unchanged) {
                    unset($data['current_quantity'], $data['unit']);
                } elseif ($ingredient->unit !== $original['unit_before']
                    || ! $before->isEqualTo((string) $ingredient->current_quantity)) {
                    throw ValidationException::withMessages([
                        'current_quantity' => 'El inventario cambió desde que abriste el ingrediente. Vuelve a abrirlo antes de ajustar la cantidad.',
                    ]);
                }
            }

            // Una petición antigua sin umbral no debe sobrescribir la
            // configuración individual, salvo cambio de unidad base.
            if (! isset($data['minimum_stock']) && isset($data['unit']) && $data['unit'] !== $ingredient->unit) {
                $data['minimum_stock'] = Ingredient::defaultMinimumStock($data['unit']);
            }

            $ingredient->update($data + ['active' => $request->has('active')]);
            Product::refreshRecipeStock([$ingredient->id]);
        });

        return redirect()->route('ingredients.index')
            ->with('success', 'Inventario actualizado y productos recalculados correctamente.');
    }

    private function ingredientData(Request $request): array
    {
        $factor = in_array($request->input('unit'), ['kg', 'l'], true) ? 1000 : 1;
        $data = $request->validate([
            'name' => 'required|string|max:255',
            'unit' => 'required|string|in:g,ml,kg,l,pza',
            'current_quantity' => ['required', Decimal::rule(max: intdiv(Decimal::MAX_AMOUNT, $factor))],
            'minimum_stock' => ['sometimes', 'required', Decimal::rule(max: intdiv(Decimal::MAX_AMOUNT, $factor))],
        ]);

        $data['current_quantity'] = Decimal::format(Decimal::hundredths($data['current_quantity']) * $factor);
        if (isset($data['minimum_stock'])) {
            $data['minimum_stock'] = Decimal::format(Decimal::hundredths($data['minimum_stock']) * $factor);
        }
        $data['unit'] = match ($data['unit']) {
            'kg' => 'g',
            'l' => 'ml',
            default => $data['unit'],
        };

        return $data;
    }

    public function destroy(Ingredient $ingredient)
    {
        InventoryTransaction::run(function () use ($ingredient) {
            $ingredient->update(['active' => false]);
            Product::refreshRecipeStock([$ingredient->id]);
        });

        return redirect()
            ->route('ingredients.index')
            ->with('success', 'Ingrediente desactivado correctamente. Su historial y relaciones se conservaron.');
    }

    public function forceDelete(Ingredient $ingredient)
    {
        if (\App\Models\OrderItemConsumption::where('ingredient_id', $ingredient->id)->exists()) {
            return back()->with('error', 'Este ingrediente forma parte del consumo histórico de un ticket.');
        }

        if ($ingredient->products()->exists()) {
            return redirect()
                ->route('ingredients.index')
                ->with('error', 'No puedes eliminar definitivamente este ingrediente porque está asociado a uno o más productos.');
        }

        if ($ingredient->extras()->exists()) {
            return redirect()
                ->route('ingredients.index')
                ->with('error', 'No puedes eliminar definitivamente este ingrediente porque está asociado a uno o más extras.');
        }

        if ($ingredient->inventoryMovements()->exists()) {
            return redirect()
                ->route('ingredients.index')
                ->with('error', 'No puedes eliminar definitivamente este ingrediente porque tiene movimientos de inventario registrados.');
        }

        $ingredient->delete();

        return redirect()
            ->route('ingredients.index')
            ->with('success', 'Ingrediente eliminado definitivamente porque no tenía productos, extras ni movimientos asociados.');
    }
    
}

<?php

namespace App\Http\Controllers;

use App\Models\CashRegister;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Ingredient;
use App\Models\Order;
use App\Models\Product;
use App\Models\Setting;
use App\Services\ProcessPosSale;
use App\Services\VipPointLedger;
use App\Support\Decimal;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Throwable;

class PosController extends Controller
{
    public function index()
    {
        $activeRegister = CashRegister::onlyOpen();

        if (! $activeRegister) {
            return view('pos.index', [
                'activeRegister' => null,
                'products' => collect(),
                'categories' => collect(),
                'ingredients' => collect(),
                'customers' => collect(),
                'pointValueInCents' => null,
            ]);
        }

        $categories = Category::where('active', true)->orderBy('name')->get();
        $products = Product::with(['category', 'extras.ingredients', 'ingredients'])
            ->where('active', true)->orderBy('name')->get();
        $ingredients = Ingredient::where('active', true)->get()->mapWithKeys(
            fn (Ingredient $ingredient) => [$ingredient->id => $ingredient->availableHundredths()]
        );
        $customers = Customer::where('active', true)->latest()->get();
        $pointValueInCents = Setting::vipPointValueInCents();

        return view('pos.index', compact('categories', 'products', 'ingredients', 'customers', 'activeRegister', 'pointValueInCents'));
    }

    public function storeCustomer(Request $request)
    {
        if (! $request->user()->active || ! in_array($request->user()->role, ['admin', 'gerente'], true)) {
            return response()->json(['success' => false, 'message' => 'Acceso denegado. Solicita a un Gerente crear al cliente VIP.'], 403);
        }

        $data = $request->validate([
            'name' => 'required|string|max:255',
            'phone' => 'required|string|max:255|unique:customers,phone',
            'earn_points' => 'sometimes|boolean',
        ]);

        try {
            $customer = VipPointLedger::openCustomer($data['name'], $data['phone'], $request->user()->id,
                earnPoints: $request->boolean('earn_points', true));

            return response()->json(['success' => true, 'customer' => $customer]);
        } catch (ValidationException|ConflictHttpException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            report($exception);

            return response()->json(['success' => false, 'message' => 'No se pudo registrar al cliente VIP.'], 500);
        }
    }

    public function store(Request $request, ProcessPosSale $sale)
    {
        try {
            $data = $request->validate([
                'discount_percent' => 'sometimes|required|integer:strict|between:0,100',
                'discount_fixed' => ['sometimes', 'required', 'prohibits:discount_percent', Decimal::rule()],
                'checkout_key' => 'sometimes|required|uuid',
                'order_id' => 'prohibited',
                'cash_register_id' => 'sometimes|required|integer|min:1',
                'payment_method' => 'required|string|in:efectivo,tarjeta,puntos',
                'customer_id' => 'nullable|required_if:payment_method,puntos|integer|min:1',
                'cash_received' => ['exclude_unless:payment_method,efectivo', 'sometimes', 'required', Decimal::rule()],
                'items' => 'required|array|list|min:1',
                'items.*' => 'required|array',
                'items.*.product_id' => 'required|integer|min:1',
                'items.*.quantity' => 'required|integer:strict|min:1|max:'.Product::MAX_STOCK,
                'items.*.extras' => 'nullable|array|list',
                'items.*.extras.*' => 'required|array',
                'items.*.extras.*.id' => 'required|integer|min:1',
            ], [
                'discount_fixed.prohibits' => 'Selecciona una sola modalidad de descuento.',
                'discount_fixed.required' => 'Indica el importe del descuento.',
                'discount_percent.*' => 'Indica un porcentaje entero entre 0 y 100.',
                'payment_method.*' => 'Selecciona un método de pago válido.',
                'customer_id.*' => 'Selecciona un cliente VIP válido para este cobro.',
                'cash_received.required' => 'Indica el importe de efectivo recibido.',
                'items.*' => 'Agrega al menos una línea válida al carrito.',
                'items.*.product_id.*' => 'Selecciona un producto válido.',
                'items.*.quantity.*' => 'La cantidad de cada producto debe ser un entero positivo.',
                'items.*.extras.*' => 'Revisa los extras seleccionados en esta línea.',
            ]);

            $order = $sale->execute($data, $request->user()->id);
        } catch (AuthorizationException $exception) {
            return response()->json(['success' => false, 'message' => $exception->getMessage()], 403);
        } catch (ValidationException $exception) {
            return response()->json([
                'success' => false,
                'message' => collect($exception->errors())->flatten()->first(),
                'errors' => $exception->errors(),
            ], 422);
        } catch (ConflictHttpException $exception) {
            return response()->json(['success' => false, 'message' => $exception->getMessage()], 409);
        } catch (Throwable $exception) {
            report($exception);

            return response()->json([
                'success' => false,
                'message' => 'No se pudo completar la venta. Revisa el historial antes de intentar otro cobro.',
            ], 500);
        }

        return response()->json([
            'success' => true,
            'message' => 'Venta procesada con éxito.',
            'order_id' => $order->id,
            'subtotal' => $order->subtotalBeforeDiscount(),
            'discount_percent' => $order->discount_percent,
            'discount_amount' => $order->discount_amount,
            'total' => Decimal::format(Decimal::hundredths($order->total)),
            'points_earned' => $order->points_earned,
            'points_used' => $order->points_used,
            'cash_received' => $order->cash_received,
            'cash_change' => $order->cash_change,
        ]);
    }

    public function ticket(Request $request, Order $order)
    {
        $order->load(['items.product', 'user', 'customer']);

        $received = $order->cash_received;
        $change = $order->cash_change;
        $pointsEarned = $order->points_earned;
        $pointsUsed = $order->points_used;
        if ($pointsUsed === 0 && $order->items->every(fn ($item) => $item->manual_stock_units === null)) {
            $pointsUsed = null;
        }

        $isReprint = $request->boolean('reprint');

        return view('pos.ticket', compact(
            'order', 'received', 'change', 'pointsEarned', 'pointsUsed', 'isReprint'
        ));
    }
}

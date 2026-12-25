<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\Setting;
use App\Services\VipPointLedger;
use App\Support\Decimal;
use App\Support\InventoryTransaction;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;

class VipManagementController extends Controller
{
    // Vista principal del panel VIP
    public function index(Request $request)
    {
        if (!in_array(Auth::user()->role, ['admin', 'gerente'])) {
            abort(403, 'Acceso denegado. Solo administradores y gerentes.');
        }

        $moneyForOnePoint = Setting::firstOrCreate(
            ['key' => 'vip_money_for_point'],
            ['value' => '10']
        )->value;

        $pointValue = Setting::firstOrCreate(
            ['key' => 'vip_point_value'],
            ['value' => '1']
        )->value;

        $query = Customer::withCount('orders')->with([
            'pointMovements' => fn ($ledger) => $ledger->with('user:id,name')->latest('id')->limit(5),
        ])->latest()->orderByDesc('id');

        if ($request->filled('search')) {
            $query->where(function ($q) use ($request) {
                $q->whereLike('name', '%' . $request->search . '%')
                ->orWhereLike('phone', '%' . $request->search . '%');
            });
        }

        $totalCustomers = (clone $query)->count();
        $activeCustomers = (clone $query)->where('active', true)->count();
        $inactiveCustomers = (clone $query)->where('active', false)->count();
        $earningCustomers = (clone $query)->where('earn_points', true)->count();

        if ($request->filled('status')) {
            if ($request->status === 'active') {
                $query->where('active', true);
            }

            if ($request->status === 'inactive') {
                $query->where('active', false);
            }
        }

        if (in_array($request->status, ['earning', 'paused'], true)) {
            $query->where('earn_points', $request->status === 'earning');
        }

        $perPage = $request->integer('per_page', 10);

        if (! in_array($perPage, [10, 20, 50, 100])) {
            $perPage = 10;
        }

        $customers = $query->paginate($perPage)->withQueryString();

        $totalPoints = Customer::sum('points');
        $estimatedPointsValue = $totalPoints * (float) $pointValue;

        return view('vip.index', compact(
            'customers',
            'moneyForOnePoint',
            'pointValue',
            'totalCustomers',
            'earningCustomers',
            'activeCustomers',
            'inactiveCustomers',
            'totalPoints',
            'estimatedPointsValue'
        ));
    }

    // Guardar ajustes (EXCLUSIVO DE ADMINISTRADOR)
    public function updateSettings(Request $request)
    {
        if (Auth::user()->role !== 'admin') {
            return redirect()->route('vip.index')->with('error', 'Solo el Administrador principal puede cambiar el valor de los puntos.');
        }

        $data = $request->validate([
            'money_for_point' => ['required', Decimal::rule(min: 100)],
            'point_value' => ['required', Decimal::rule(min: 1)],
        ]);

        InventoryTransaction::run(function () use ($data) {
            Setting::updateOrCreate(['key' => 'vip_money_for_point'], ['value' => $data['money_for_point']]);
            Setting::updateOrCreate(['key' => 'vip_point_value'], ['value' => $data['point_value']]);
        });

        return redirect()->route('vip.index')->with('success', 'Configuración de Puntos actualizada correctamente.');
    }

    public function history(Request $request, Customer $customer)
    {
        abort_unless($request->user()->active, 403);
        $movements = $customer->pointMovements()->with('user:id,name')->orderBy('id')->paginate(15);

        return view('vip.history', compact('customer', 'movements'));
    }

    // Crear cliente desde el panel
    public function storeCustomer(Request $request)
    {
        abort_unless($request->user()->active, 403);
        $data = $request->validate([
            'name' => 'required|string|max:255',
            'phone' => 'required|string|max:255|unique:customers,phone',
            'points' => 'required|integer|min:0|max:'.Customer::MAX_POINTS,
            'earn_points' => 'sometimes|boolean',
            'points_reason' => 'nullable|string|max:255',
        ]);

        VipPointLedger::openCustomer($data['name'], $data['phone'], $request->user()->id,
            (int) $data['points'], $data['points_reason'] ?? null, $request->boolean('earn_points', true));

        return redirect()
            ->route('vip.index')
            ->with('success', 'Cliente VIP registrado con éxito.');
    }

    // Actualizar puntos o datos manualmente
    public function updateCustomer(Request $request, Customer $customer)
    {
        abort_unless($request->user()->active, 403);
        $data = $request->validate([
            'name' => 'required|string|max:255',
            'phone' => 'required|string|max:255|unique:customers,phone,'.$customer->id,
            'points' => 'required|integer|min:0|max:'.Customer::MAX_POINTS,
            'points_before' => 'required|integer|min:0|max:'.Customer::MAX_POINTS,
            'points_version' => 'nullable|integer|min:0',
            'earn_points' => 'sometimes|boolean',
            'points_reason' => 'nullable|string|max:255',
        ]);

        InventoryTransaction::run(function () use ($request, $customer, $data) {
            $customer = Customer::lockForUpdate()->findOrFail($customer->id);
            VipPointLedger::adjust($customer, $request->user()->id, (int) $data['points_before'],
                (int) $data['points'], isset($data['points_version']) ? (int) $data['points_version'] : null, $data['points_reason'] ?? null);

            $customer->update(Arr::only($data, ['name', 'phone', 'earn_points']) + [
                'active' => $request->has('active'),
            ]);
        });

        return redirect()
            ->route('vip.index')
            ->with('success', 'Datos, puntos y estado del cliente actualizados.');
    }

    // Eliminar cliente VIP
    public function destroyCustomer(Customer $customer)
    {
        $customer->update([
            'active' => false,
        ]);

        return redirect()
            ->route('vip.index')
            ->with('success', 'Cliente VIP dado de baja correctamente. Su historial de compras se conservará.');
    }

    public function forceDeleteCustomer(Request $request, Customer $customer)
    {
        abort_unless($request->user()->active, 403);
        $deleted = InventoryTransaction::run(function () use ($customer) {
            $customer = Customer::lockForUpdate()->findOrFail($customer->id);

            if ($customer->orders()->exists() || $customer->pointMovements()->exists() || $customer->points !== 0) {
                return false;
            }

            return $customer->delete();
        });

        if (! $deleted) {
            return redirect()->route('vip.index')
                ->with('error', 'El cliente conserva saldo o historial. Puedes mantenerlo dado de baja.');
        }

        return redirect()
            ->route('vip.index')
            ->with('success', 'Cliente VIP eliminado definitivamente porque no tenía ventas asociadas.');
    }
}

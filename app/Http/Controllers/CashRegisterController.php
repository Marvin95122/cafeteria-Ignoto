<?php

namespace App\Http\Controllers;

use App\Models\CashRegister;
use App\Models\Expense;
use App\Models\Order;
use App\Services\CashRegisterTotals;
use App\Services\ChangeOrderState;
use App\Services\RecordCashMovement;
use App\Support\CashAuthorization;
use App\Support\Decimal;
use App\Support\InventoryTransaction;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

class CashRegisterController extends Controller
{
    public function __construct(private readonly ChangeOrderState $orderState) {}

    public function index(Request $request)
    {
        CashAuthorization::requireActive($request);
        $activeRegister = CashRegister::onlyOpen()?->load('user');
        $orders = collect();
        $expenses = collect();
        $stats = [];
        if ($activeRegister) {
            [$orders, $expenses] = $this->entries($activeRegister);
            $stats = CashRegisterTotals::for($activeRegister, $orders, $expenses);
        }
        $visibleOrders = $this->filterTickets($request, $orders);
        $statusFilter = $request->input('status', 'cerrada');
        $request->validate(['from' => 'nullable|date_format:Y-m-d', 'to' => 'nullable|date_format:Y-m-d']);
        $from = $request->input('from');
        $to = $request->input('to');
        $history = CashRegister::with(['user', 'closedBy'])->latest('opened_at')
            ->when(in_array($statusFilter, ['abierta', 'cerrada'], true), fn ($query) => $query->where('status', $statusFilter))
            ->when($from, fn ($query) => $query->where('opened_at', '>=', $request->date('from')->startOfDay()->utc()))
            ->when($to, fn ($query) => $query->where('opened_at', '<=', $request->date('to')->endOfDay()->utc()))
            ->paginate(10)->withQueryString();

        $unassigned = $request->user()->role === 'admin'
            ? Order::whereNull('cash_register_id')->with(['canceller', 'stateChanges.user', 'stateChanges.pointMovements', 'refunds.requester', 'refunds.resolution.user'])
                ->latest('id')->paginate(5, ['*'], 'sin_turno')->withQueryString()
            : null;

        return view('cash_registers.index', compact(
            'activeRegister', 'stats', 'expenses', 'history', 'orders', 'visibleOrders', 'statusFilter', 'from', 'to', 'unassigned'
        ) + ['salesPoints' => $stats['sales_points'] ?? 0]);
    }

    public function show(Request $request, CashRegister $cashRegister)
    {
        CashAuthorization::requireActive($request);
        $cashRegister->load(['user', 'closedBy']);
        [$orders, $expenses] = $this->entries($cashRegister);
        $visibleOrders = $this->filterTickets($request, $orders);
        $stats = CashRegisterTotals::for($cashRegister, $orders, $expenses);
        $start = $cashRegister->opened_at;
        $end = $cashRegister->closed_at ?? now();
        $adjustments = $cashRegister->adjustments()->with('user')->latest('id')->get();
        $payoutRegister = CashRegister::onlyOpen();

        return view('cash_registers.show', compact(
            'cashRegister', 'expenses', 'orders', 'visibleOrders', 'stats', 'start', 'end', 'adjustments', 'payoutRegister'
        ));
    }

    private function filterTickets(Request $request, \Illuminate\Support\Collection $orders): \Illuminate\Support\Collection
    {
        return in_array($request->tickets, ['completado', 'cancelado'], true)
            ? $orders->where('status', $request->tickets)
            : $orders;
    }

    private function entries(CashRegister $register): array
    {
        $register->load('movements.user');

        return [
            $register->orders()->with(['user', 'discountAuthorizer', 'customer', 'canceller', 'items.product', 'items.consumptions', 'inventoryManifest',
                'stateChanges.user', 'stateChanges.pointMovements', 'latestStateChange', 'refunds.requester', 'refunds.resolution.user'])
                ->withExists([
                    'refunds as has_pending_refund' => fn ($query) => $query->pending(),
                    'refunds as has_confirmed_refund' => fn ($query) => $query->whereHas('resolution', fn ($row) => $row->where('kind', 'confirmado')),
                ])->latest('id')->get(),
            $register->expenses()->with(['user', 'canceller', 'refundResolution.refund'])->withExists('refundResolution')->latest('id')->get(),
        ];
    }

    public function open(Request $request)
    {
        $data = $request->validate(['opening_amount' => ['required', Decimal::rule()]]);

        return $this->mutate($request, function () use ($request, $data) {
            InventoryTransaction::run(function () use ($request, $data) {
                if (CashRegister::where('status', 'abierta')->exists()) {
                    throw ValidationException::withMessages(['caja' => 'Ya existe una caja abierta.']);
                }

                try {
                    CashRegister::create($data + [
                        'user_id' => $request->user()->id, 'status' => 'abierta', 'opened_at' => now(),
                    ]);
                } catch (UniqueConstraintViolationException $exception) {
                    if (! str_contains($exception->getMessage(), 'cash_registers_single_open')) {
                        throw $exception;
                    }
                    throw ValidationException::withMessages(['caja' => 'Otro usuario ya abrió la caja. Actualiza la pantalla.']);
                }
            });
        }, 'Caja abierta correctamente.');
    }

    public function storeMovement(Request $request, RecordCashMovement $service, ?int $movement = null)
    {
        $rules = [
            'cash_register_id' => 'required|integer|min:1',
            'request_key' => 'required|uuid',
        ];
        if ($movement === null) {
            $rules += [
                'type' => 'required|in:ingreso,egreso,traspaso',
                'method' => 'required|in:efectivo,tarjeta',
                'amount' => ['required', Decimal::rule(min: 1)],
                'concept' => 'required|string|max:120',
            ];
        }

        $data = CashAuthorization::confirm($request, $rules, 'reason', $movement !== null);

        return $this->mutate($request, fn () => $service->execute($request->user(), $data, $movement),
            $movement === null ? 'Movimiento registrado.' : 'Reverso registrado en el turno.');
    }

    public function storeExpense(Request $request)
    {
        $data = $request->validate([
            'cash_register_id' => 'required|integer|min:1',
            'description' => 'required|string|max:255',
            'amount' => ['required', Decimal::rule(min: 100)],
            'category' => 'required|string|max:255',
        ]);

        return $this->mutate($request, function () use ($request, $data) {
            InventoryTransaction::run(function () use ($request, $data) {
                $register = $this->lockOpen($data['cash_register_id']);
                $register->expenses()->create($data + ['user_id' => $request->user()->id, 'status' => 'activo']);
            });
        }, 'Gasto registrado.');
    }

    public function close(Request $request)
    {
        $data = $request->validate([
            'cash_register_id' => 'required|integer|min:1',
            'actual_amount' => ['required', Decimal::rule()],
            'notes' => 'nullable|string|max:1000',
        ]);

        return $this->mutate($request, function () use ($request, $data) {
            InventoryTransaction::run(function () use ($request, $data) {
                $register = $this->lockOpen($data['cash_register_id']);
                $register->fill([
                    'actual_amount' => $data['actual_amount'],
                    'closed_by' => $request->user()->id,
                    'notes' => $data['notes'] ?? null,
                    'status' => 'cerrada',
                    'closed_at' => now(),
                ]);
                $register->fill(CashRegisterTotals::amountsForUpdate($register));
                $register->closing_snapshot = [
                    'source' => 'cierre',
                    'opening_amount' => $register->opening_amount,
                    'expected_amount' => $register->expected_amount,
                    'actual_amount' => $register->actual_amount,
                    'difference_amount' => $register->difference_amount,
                    'closed_at' => $register->closed_at->toDateTimeString(),
                    'closed_by' => $register->closed_by,
                    'notes' => $register->notes,
                ];
                $register->save();
            });
        }, 'Corte registrado con el efectivo esperado calculado en caja.');
    }

    private function lockOpen(int $id): CashRegister
    {
        $register = CashRegister::whereKey($id)->where('status', 'abierta')->lockForUpdate()->first();
        if (! $register) {
            throw ValidationException::withMessages(['caja' => 'Este turno ya está cerrado o no está disponible. Actualiza la página.']);
        }

        return $register;
    }

    public function cancelOrder(Request $request, Order $order)
    {
        return $this->changeOrder($request, $order, null, restore: false);
    }

    public function cancelOrderFromCut(Request $request, CashRegister $cashRegister, Order $order)
    {
        return $this->changeOrder($request, $order, $cashRegister, restore: false);
    }

    public function restoreOrderFromCut(Request $request, CashRegister $cashRegister, Order $order)
    {
        return $this->changeOrder($request, $order, $cashRegister, restore: true);
    }

    private function changeOrder(Request $request, Order $order, ?CashRegister $register, bool $restore)
    {
        $reasonField = $restore ? 'restore_reason' : 'cancellation_reason';
        $rules = ['version' => 'required|integer|min:0'];
        if (! $restore) {
            $rules += [
                'action_type' => 'required|in:devolver,merma',
                'payout_register_id' => 'nullable|integer|min:1',
            ];
        }
        $data = $this->authorizeChange($request, $reasonField, $register !== null, $rules);
        $message = match (true) {
            $restore => 'Ticket habilitado y corte actualizado.',
            $order->cash_register_id === null => 'Merma registrada para el ticket sin turno verificable.',
            default => 'Ticket cancelado y corte actualizado.',
        };

        return $this->mutate($request, fn () => $this->orderState->execute(
            $order->id, $register?->id, $data['version'], $request->user(),
            $data[$reasonField], $data['action_type'] ?? null,
            isset($data['payout_register_id']) ? (int) $data['payout_register_id'] : null,
        ), $message, $register);
    }

    public function adjust(Request $request, CashRegister $cashRegister)
    {
        $data = $this->authorizeChange($request, 'adjustment_reason', true, [
            'opening_amount' => ['required', Decimal::rule()],
            'actual_amount' => ['nullable', Decimal::rule()],
            'notes' => 'nullable|string|max:1000',
        ]);

        return $this->mutate($request, function () use ($request, $cashRegister, $data) {
            InventoryTransaction::run(function () use ($request, $cashRegister, $data) {
                $register = CashRegister::lockForUpdate()->findOrFail($cashRegister->id);
                $changes = ['opening_amount' => $data['opening_amount'], 'notes' => $data['notes'] ?? null];
                if ($register->status === 'cerrada') {
                    if (! isset($data['actual_amount'])) {
                        throw ValidationException::withMessages(['actual_amount' => 'Captura el monto contado para corregir un corte cerrado.']);
                    }

                    $changes['actual_amount'] = $data['actual_amount'];
                }

                $register->fill($changes);
                $changes += CashRegisterTotals::amountsForUpdate($register);
                $count = CashRegisterTotals::auditChanges($register, $changes, $request->user()->id, $data['adjustment_reason']);
                if ($count === 0) {
                    throw ValidationException::withMessages(['caja' => 'El corte ya registra esos valores.']);
                }

                $register->update($changes);
            });
        }, 'Corrección administrativa guardada.', $cashRegister);
    }

    public function destroyExpense(Request $request, Expense $expense)
    {
        return $this->changeExpense($request, $expense, null, restore: false);
    }

    public function cancelExpenseFromCut(Request $request, CashRegister $cashRegister, Expense $expense)
    {
        return $this->changeExpense($request, $expense, $cashRegister, restore: false);
    }

    public function restoreExpenseFromCut(Request $request, CashRegister $cashRegister, Expense $expense)
    {
        return $this->changeExpense($request, $expense, $cashRegister, restore: true);
    }

    private function changeExpense(Request $request, Expense $expense, ?CashRegister $selected, bool $restore)
    {
        $reasonField = $restore ? 'restore_reason' : 'cancellation_reason';
        $data = $this->authorizeChange($request, $reasonField, $selected !== null, ['version' => 'required|integer|min:0']);
        $reason = $data[$reasonField];
        $version = (int) $data['version'];
        $userId = $request->user()->id;

        return $this->mutate($request, function () use ($expense, $selected, $restore, $reason, $userId, $version) {
            InventoryTransaction::run(function () use ($expense, $selected, $restore, $reason, $userId, $version) {
                $expense = Expense::lockForUpdate()->findOrFail($expense->id);
                $register = CashRegister::lockForUpdate()->findOrFail($expense->cash_register_id);

                if (($selected && $register->id !== $selected->id) || (! $selected && $register->status !== 'abierta')) {
                    throw ValidationException::withMessages(['gasto' => 'Este gasto no pertenece al turno seleccionado.']);
                }
                if ($expense->refundResolution()->exists()) {
                    throw ValidationException::withMessages(['gasto' => 'La salida por cancelación forma parte del historial financiero.']);
                }

                $before = $restore ? 'cancelado' : 'activo';
                $after = $restore ? 'activo' : 'cancelado';
                if ($expense->status !== $before || $expense->lifecycle_version !== $version) {
                    throw ValidationException::withMessages(['gasto' => 'El gasto ya cambió de estado. Actualiza el corte.']);
                }

                $expense->update([
                    'status' => $after,
                    'lifecycle_version' => $version + 1,
                    'cancelled_by' => $restore ? null : $userId,
                    'cancellation_reason' => $restore ? null : $reason,
                    'cancelled_at' => $restore ? null : now(),
                ]);

                $register->adjustments()->create([
                    'user_id' => $userId,
                    'field_name' => "Gasto #{$expense->id}",
                    'old_value' => $before,
                    'new_value' => $after,
                    'reason' => $reason,
                ]);
                CashRegisterTotals::recalculate($register, $userId, "Gasto #{$expense->id} · {$reason}");
            });
        }, $restore ? 'Gasto habilitado y corte actualizado.' : 'Gasto cancelado y corte actualizado.', $selected);
    }

    private function authorizeChange(Request $request, string $reasonField, bool $adminOnly, array $rules = []): array
    {
        return CashAuthorization::confirm($request, $rules, $reasonField, $adminOnly);
    }

    private function mutate(Request $request, Closure $operation, string $message, ?CashRegister $redirect = null)
    {
        abort_unless($request->user()?->active, 403);

        try {
            $operation();
        } catch (ValidationException|HttpExceptionInterface $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            report($exception);
            $message = 'No se pudo aplicar el cambio. Revisa el estado del corte antes de reintentar.';

            return $request->expectsJson() ? response()->json(['message' => $message], 500) : back()->with('error', $message);
        }

        return $request->expectsJson()
            ? response()->json(['message' => $message])
            : ($redirect ? redirect()->route('cash_registers.show', $redirect) : back())->with('success', $message);
    }
}

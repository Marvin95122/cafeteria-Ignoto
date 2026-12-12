<?php

namespace App\Services;

use App\Models\CashRegister;
use App\Models\Order;
use App\Models\User;
use App\Support\Decimal;
use App\Support\InventoryTransaction;
use Illuminate\Validation\ValidationException;

final class ChangeOrderState
{
    public function __construct(private readonly OrderRefunds $refunds) {}

    public function execute(
        int $orderId,
        ?int $registerId,
        int $version,
        User $actor,
        string $reason,
        ?string $cancellationAction = null,
        ?int $payoutRegisterId = null,
    ): void {
        InventoryTransaction::run(function () use ($orderId, $registerId, $version, $actor, $reason, $cancellationAction, $payoutRegisterId) {
            $restore = $cancellationAction === null;
            $order = Order::lockForUpdate()->findOrFail($orderId);
            $register = $this->resolveRegister($order, $registerId, $actor, $cancellationAction);
            $expected = $restore ? 'cancelado' : 'completado';

            if ($order->status !== $expected || $order->lifecycle_version !== $version) {
                $this->reject('El ticket ya cambió de estado. Actualiza el corte antes de continuar.');
            }

            $payout = null;
            if ($restore) {
                $previous = $order->stateChanges()->where('version', $version)->first();
                if (! $previous || $previous->operation !== 'cancelacion') {
                    $this->reject('La cancelación anterior no tiene ajustes verificables. Solicita una revisión administrativa.');
                }

                if ($order->refunds()->whereHas('resolution', fn ($query) => $query->where('kind', 'confirmado'))->exists()) {
                    $this->reject('El ticket ya registra una devolución de dinero y no puede habilitarse.');
                }
                if ($order->refunds()->pending()->exists()) {
                    $this->reject('Hay una solicitud histórica que requiere revisión antes de habilitar el ticket.');
                }
                if (! $previous->refunds_separated && $order->payment_method !== 'puntos' && Decimal::hundredths($order->total) !== 0) {
                    $this->reject('No se puede comprobar si esta cancelación anterior devolvió dinero. Solicita una revisión.');
                }
                $action = $previous->inventory_action;
                $separated = $previous->refunds_separated;
            } else {
                $action = $cancellationAction;
                $payout = $this->refunds->prepare($order, $payoutRegisterId);
                $separated = true;
            }

            $event = $order->stateChanges()->create([
                'cash_register_id' => $register?->id,
                'user_id' => $actor->id,
                'version' => $version + 1,
                'operation' => $restore ? 'reactivacion' : 'cancelacion',
                'inventory_action' => $action,
                'reason' => $reason,
                'refunds_separated' => $separated,
            ]);

            if ($action === 'devolver') {
                OrderInventory::apply($order, $event, $restore);
            }

            VipPointLedger::reverse($order, $event, $restore);

            $changed = Order::whereKey($order->id)->where('status', $expected)
                ->where('lifecycle_version', $version)->update([
                    'status' => $restore ? 'completado' : 'cancelado',
                    'lifecycle_version' => $version + 1,
                    'cancellation_action' => $restore ? null : $action,
                    'cancellation_reason' => $restore ? null : $reason,
                    'cancelled_by' => $restore ? null : $actor->id,
                    'cancelled_at' => $restore ? null : now()->utc(),
                ]);
            if (! $changed) {
                $this->reject('El ticket ya cambió de estado. Actualiza el corte antes de continuar.');
            }
            if ($payout !== null) {
                $this->refunds->recordCancellation($order, $event, $payout);
            }

            if ($register) {
                $register->adjustments()->create([
                    'user_id' => $actor->id,
                    'field_name' => "Ticket #{$order->id}",
                    'old_value' => $expected,
                    'new_value' => $restore ? 'completado' : "cancelado · {$action}",
                    'reason' => $reason,
                ]);
                $paidHere = ($payout['cash'] ?? false) && $payout['register']->id === $register->id;
                if (! $paidHere && $register->status === 'abierta') {
                    CashRegisterTotals::recalculate($register, $actor->id, "Ticket #{$order->id} · {$reason}");
                }
            }
        });
    }

    private function resolveRegister(Order $order, ?int $registerId, User $actor, ?string $action): ?CashRegister
    {
        if ($registerId !== null && $order->cash_register_id !== $registerId) {
            $this->reject('Este ticket no pertenece al corte seleccionado.');
        }

        $register = CashRegister::lockForUpdate()->find($order->cash_register_id);
        if ($registerId === null && $register?->status !== 'abierta') {
            if ($order->cash_register_id === null && $actor->role === 'admin' && $action === 'merma' && $order->payment_method === 'puntos') {
                return null;
            }

            $this->reject('Gestiona este ticket desde su corte. Los movimientos de dinero necesitan un turno de origen verificable.');
        }

        return $register;
    }

    private function reject(string $message): never
    {
        throw ValidationException::withMessages(['ticket' => $message]);
    }
}

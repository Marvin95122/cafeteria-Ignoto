<?php

namespace App\Services;

use App\Models\CashRegister;
use App\Models\Order;
use App\Models\OrderStateChange;
use App\Support\Decimal;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class OrderRefunds
{
    /**
     * Valida el desembolso con el ticket bloqueado en la transacción de cancelación.
     */
    public function prepare(Order $order, ?int $payoutRegisterId): ?array
    {
        if ($order->payment_method === 'puntos') {
            return null;
        }
        $cents = Decimal::hundredths($order->total);
        if ($cents === null || ! in_array($order->payment_method, ['efectivo', 'tarjeta'], true) || ! $order->cash_register_id) {
            self::reject('ticket', 'El ticket no conserva un pago y turno de origen verificables. Solicita una revisión.');
        }
        if ($cents === 0) {
            return null;
        }
        if ($order->refunds()->whereDoesntHave('resolution', fn ($query) => $query->where('kind', 'cancelado'))->exists()) {
            self::reject('ticket', 'El ticket ya tiene un desembolso o una solicitud anterior que requiere revisión.');
        }

        $register = CashRegister::onlyOpen(lock: true);
        $cash = $order->payment_method === 'efectivo';
        if ($cash && ! $register) {
            self::reject('caja', 'Abre una caja para poder devolver el efectivo y cancelar este ticket.');
        }
        if ($cash && $payoutRegisterId !== $register->id) {
            self::reject('caja', 'La caja que entrega el dinero cambió. Actualiza la pantalla antes de cancelar el ticket.');
        }

        return ['cents' => $cents, 'register' => $register, 'cash' => $cash];
    }

    public function recordCancellation(Order $order, OrderStateChange $event, array $payout): void
    {
        $register = $payout['register'];
        $amount = $payout['cents'];
        $refund = $order->refunds()->create([
            'order_state_change_id' => $event->id,
            'requested_by' => $event->user_id,
            'requested_cents' => $amount,
            'request_key' => (string) Str::uuid(),
            'method' => $order->payment_method,
            'reason' => $event->reason,
            'source' => 'cancelacion',
        ]);
        $expense = $payout['cash'] ? $register->expenses()->create([
            'user_id' => $event->user_id,
            'description' => "Devolución en efectivo del ticket #{$order->id}",
            'category' => 'Devolución de ticket',
            'amount' => Decimal::format($amount),
            'status' => 'activo',
        ]) : null;

        $refund->resolution()->create([
            'kind' => 'confirmado',
            'user_id' => $event->user_id,
            'confirmed_cents' => $amount,
            'cash_register_id' => $register?->id,
            'expense_id' => $expense?->id,
        ]);

        if ($expense) {
            CashRegisterTotals::recalculate($register, $event->user_id, "Devolución en efectivo · Ticket #{$order->id}");
        }
    }

    private static function reject(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}

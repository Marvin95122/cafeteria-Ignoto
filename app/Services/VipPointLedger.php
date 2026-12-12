<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderStateChange;
use App\Support\InventoryTransaction;
use App\Support\VipLedgerIntegrity;
use Illuminate\Validation\ValidationException;

final class VipPointLedger
{
    public static function openCustomer(
        string $name,
        string $phone,
        int $actorId,
        int $points = 0,
        ?string $reason = null,
        bool $earnPoints = true
    ): Customer {
        return InventoryTransaction::run(function () use ($name, $phone, $actorId, $points, $reason, $earnPoints) {
            if (Customer::where('phone', $phone)->exists()) {
                self::reject('El teléfono ya está registrado.', 'phone');
            }

            if ($points < 0 || $points > Customer::MAX_POINTS) {
                self::reject('El saldo inicial está fuera del rango permitido.', 'points');
            }

            $customer = new Customer(['name' => $name, 'phone' => $phone, 'active' => true, 'earn_points' => $earnPoints]);
            $customer->forceFill([
                'points' => 0,
                'points_opening_balance' => 0,
                'points_opening_at' => now(),
                'points_version' => 0,
            ])->save();
            $head = VipLedgerIntegrity::read($customer->getAttributes());
            $customer->forceFill(['points_ledger_head' => VipLedgerIntegrity::seal($head, 0)])->save();

            if ($points !== 0) {
                self::apply($customer, $actorId, ['saldo_inicial' => $points], self::adjustmentReason($reason));
            }

            return $customer->refresh();
        });
    }

    /**
     * Se usa con el cliente bloqueado en la transacción que guarda la ficha.
     */
    public static function adjust(
        Customer $customer,
        int $actorId,
        int $before,
        int $target,
        ?int $version,
        ?string $reason
    ): void {
        if ($target === $before) {
            return;
        }

        if ($customer->points !== $before || $customer->points_version !== $version) {
            self::reject('El saldo cambió o el formulario quedó desactualizado. Vuelve a abrir la ficha para ajustarlo.', 'points');
        }

        self::apply($customer, $actorId, ['ajuste_manual' => $target - $before], self::adjustmentReason($reason));
    }

    public static function postSale(Customer $customer, Order $order, int $actorId): void
    {
        self::apply($customer, $actorId, [
            'acumulacion' => $order->points_earned,
            'canje' => -$order->points_used,
        ], 'Cobro POS', $order->id);
    }

    public static function reverse(Order $order, OrderStateChange $event, bool $restore): void
    {
        $earned = $order->points_earned;
        $used = $order->points_used;

        if ($earned < 0 || $earned > Customer::MAX_POINTS || $used < 0 || $used > Customer::MAX_POINTS || ($order->payment_method === 'puntos'
            && (! $order->customer_id || ($used === 0 && $order->total > 0)))) {
            self::reject('El ticket no conserva los datos VIP necesarios. Solicita una revisión administrativa.');
        }

        if ($earned === 0 && $used === 0 && ! $order->customer_id) {
            return;
        }

        $customer = Customer::lockForUpdate()->find($order->customer_id);
        if (! $customer) {
            self::reject('El ticket tiene puntos históricos, pero su cliente VIP no está identificado. Solicita una revisión administrativa.');
        }

        if ($restore && $customer->points < $used) {
            self::reject('El saldo VIP no cubre el canje que se va a reactivar.');
        }

        $movements = $restore
            ? ['canje_reactivado' => -$used, 'acumulacion_reactivada' => $earned]
            : ['canje_restituido' => $used, 'acumulacion_retirada' => -$earned];

        self::apply($customer, $event->user_id, $movements, $event->reason, $order->id, $event->id);
    }

    private static function apply(
        Customer $customer,
        int $actorId,
        array $movements,
        string $reason,
        ?int $orderId = null,
        ?int $eventId = null
    ): void {
        $head = VipLedgerIntegrity::read($customer->getRawOriginal());
        $version = $customer->points_version;
        $savedHead = $customer->points_ledger_head;
        if ($head === null || $savedHead === null || ! hash_equals($savedHead, VipLedgerIntegrity::seal($head, $version))) {
            self::reject('El saldo del cliente no coincide con su apertura y movimientos auditados. Solicita una revisión administrativa.');
        }

        $movements = array_filter($movements, fn (int $points) => $points !== 0);
        if ($movements === []) {
            return;
        }

        $before = $customer->points;
        $entries = self::entries($before, $movements)
            ?? self::entries($before, array_reverse($movements, true));
        if ($entries === null) {
            self::reject('El saldo VIP no permite aplicar este cambio. Revisa los puntos del cliente antes de continuar.');
        }

        foreach ($entries as $entry) {
            $movement = $customer->pointMovements()->create($entry + [
                'order_id' => $orderId,
                'user_id' => $actorId,
                'order_state_change_id' => $eventId,
                'reason' => $reason,
            ]);
            $head = VipLedgerIntegrity::append($head, $movement->getAttributes());
        }

        $updated = Customer::whereKey($customer->id)->where('points', $before)
            ->where('points_version', $version)->where('points_ledger_head', $savedHead)
            ->update([
                'points' => end($entries)['balance_after'],
                'points_version' => $version + 1,
                'points_ledger_head' => VipLedgerIntegrity::seal($head, $version + 1),
            ]);
        if (! $updated) {
            self::reject('El saldo VIP cambió durante la operación. Actualiza la pantalla e intenta de nuevo.');
        }
    }

    private static function entries(int $before, array $movements): ?array
    {
        $entries = [];
        foreach ($movements as $type => $points) {
            $after = $before + $points;
            if ($after < 0 || $after > Customer::MAX_POINTS) {
                return null;
            }

            $entries[] = ['type' => $type, 'points' => $points, 'balance_before' => $before, 'balance_after' => $after];
            $before = $after;
        }

        return $entries;
    }

    private static function adjustmentReason(?string $reason): string
    {
        $reason = trim($reason ?? '');
        if (mb_strlen($reason) < 5 || mb_strlen($reason) > 255) {
            self::reject('Escribe un motivo de 5 a 255 caracteres para registrar los puntos.', 'points_reason');
        }

        return $reason;
    }

    private static function reject(string $message, string $field = 'vip'): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}

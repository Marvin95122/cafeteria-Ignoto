<?php

namespace App\Services;

use App\Models\CashRegister;
use App\Support\Decimal;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\Eloquent\Collection as ModelCollection;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

final class CashRegisterTotals
{
    public static function for(CashRegister $register, ?Collection $orders = null, ?Collection $expenses = null): array
    {
        $orders ??= $register->orders()->get(['id', 'status', 'payment_method', 'total', 'lifecycle_version']);
        $expenses ??= $register->expenses()->select('id', 'status', 'amount')->withExists('refundResolution')->get();
        $completed = $orders->where('status', 'completado');
        $activeExpenses = $expenses->where('status', 'activo');

        $cash = $completed->where('payment_method', 'efectivo')->sum(fn ($order) => self::cents($order->total));
        $cancelledCash = new ModelCollection($orders->where('status', 'cancelado')->where('payment_method', 'efectivo')->all());
        $cancelledCash->loadMissing('latestStateChange');
        $retainedCash = $cancelledCash->sum(function ($order) {
            $event = $order->latestStateChange;

            return $event?->operation === 'cancelacion' && $event->refunds_separated && $event->version === $order->lifecycle_version
                ? self::cents($order->total)
                : 0;
        });
        $cashCollected = $cash + $retainedCash;
        $card = $completed->where('payment_method', 'tarjeta')->sum(fn ($order) => self::cents($order->total));
        $points = $completed->where('payment_method', 'puntos')->sum(fn ($order) => self::cents($order->total));
        $spent = $activeExpenses->sum(fn ($expense) => self::cents($expense->amount));
        $refundCash = $activeExpenses->where('refund_resolution_exists', true)->sum(fn ($expense) => self::cents($expense->amount));
        $refundCard = $register->refundResolutions()->where('kind', 'confirmado')
            ->whereHas('refund', fn ($query) => $query->where('method', 'tarjeta'))->sum('confirmed_cents');
        $movements = $register->relationLoaded('movements') ? $register->movements : $register->movements()->get();
        $movementCash = $movements->sum(fn ($movement) => $movement->delta('efectivo'));
        $movementCard = $movements->sum(fn ($movement) => $movement->delta('tarjeta'));
        $flow = $cashCollected - $spent + $movementCash;
        $expected = self::cents($register->opening_amount) + $flow;
        $actual = $register->actual_amount === null ? null : self::cents($register->actual_amount);

        return [
            'sales_cash' => Decimal::format($cash),
            'cash_collected' => Decimal::format($cashCollected),
            'refund_cash' => Decimal::format($refundCash),
            'refund_card' => Decimal::format((int) $refundCard),
            'sales_card' => Decimal::format($card),
            'sales_points' => Decimal::format($points),
            'total_sales' => Decimal::format($cash + $card),
            'total_expenses' => Decimal::format($spent),
            'movement_cash_cents' => $movementCash,
            'movement_card_cents' => $movementCard,
            'card_balance_cents' => $card + $movementCard,
            'expected_cash_cents' => $expected,
            'cash_flow' => Decimal::format($flow),
            'cash_flow_cents' => $flow,
            'expected_cash' => Decimal::format($expected),
            'actual_cash' => $actual === null ? null : Decimal::format($actual),
            'difference' => $actual === null ? null : Decimal::format($actual - $expected),
            'orders_count' => $completed->count(),
            'cancelled_orders_count' => $orders->where('status', 'cancelado')->count(),
            'expenses_count' => $activeExpenses->count(),
            'cancelled_expenses_count' => $expenses->where('status', 'cancelado')->count(),
            'total_tickets' => $orders->count(),
        ];
    }

    public static function amountsForUpdate(CashRegister $register): array
    {
        $stats = self::for($register);
        $expected = $stats['expected_cash'];
        $difference = $stats['difference'];

        if (abs(self::cents($expected)) > Decimal::MAX_AMOUNT
            || ($difference !== null && abs(self::cents($difference)) > Decimal::MAX_AMOUNT)) {
            throw ValidationException::withMessages(['caja' => 'Los importes calculados exceden el rango permitido para este corte.']);
        }

        return ['expected_amount' => $expected, 'difference_amount' => $difference];
    }

    public static function recalculate(CashRegister $register, int $userId, string $reason): void
    {
        $amounts = self::amountsForUpdate($register);
        self::auditChanges($register, $amounts, $userId, $reason);
        $register->update($amounts);
    }

    public static function auditChanges(CashRegister $register, array $changes, int $userId, string $reason): int
    {
        $labels = [
            'opening_amount' => 'Fondo inicial',
            'expected_amount' => 'Efectivo esperado',
            'actual_amount' => 'Efectivo contado',
            'difference_amount' => 'Diferencia',
            'notes' => 'Notas del cierre',
        ];

        $count = 0;
        foreach ($changes as $field => $value) {
            $before = $register->getOriginal($field);
            if ($field !== 'notes') {
                $before = $before === null ? null : Decimal::format(self::cents($before));
                $value = $value === null ? null : Decimal::format(self::cents($value));
            }

            if ($before === $value) {
                continue;
            }

            $register->adjustments()->create([
                'user_id' => $userId,
                'field_name' => $labels[$field],
                'old_value' => $before,
                'new_value' => $value,
                'reason' => $reason,
            ]);
            $count++;
        }

        return $count;
    }

    private static function cents(int|float|string $value): int
    {
        // Solo la lectura de importes heredados necesita redondeo.
        return BigDecimal::of((string) $value)->toScale(2, RoundingMode::HALF_UP)->getUnscaledValue()->toInt();
    }
}

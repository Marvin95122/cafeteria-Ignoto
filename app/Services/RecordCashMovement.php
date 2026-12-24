<?php

namespace App\Services;

use App\Models\CashMovement;
use App\Models\CashRegister;
use App\Models\User;
use App\Support\Decimal;
use App\Support\InventoryTransaction;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Validation\ValidationException;

final class RecordCashMovement
{
    public function execute(User $actor, array $data, ?int $originalId = null): void
    {
        try {
            InventoryTransaction::run(function () use ($actor, $data, $originalId) {
                $register = CashRegister::onlyOpen(lock: true);
                if (! $register || $register->id !== (int) $data['cash_register_id']) {
                    throw ValidationException::withMessages(['caja' => 'El turno cambió o está cerrado. Actualiza la pantalla.']);
                }

                $operator = User::lockForUpdate()->findOrFail($actor->id);
                abort_unless($operator->active && ($operator->role === 'admin'
                    || ($originalId === null && $operator->role === 'gerente')), 403);

                $key = strtolower($data['request_key']);
                if (CashMovement::where('request_key', $key)->exists()) {
                    $this->duplicate();
                }

                $entry = $register->movements()->make([
                    'user_id' => $operator->id,
                    'request_key' => $key,
                    'reason' => $data['reason'],
                    'reversal_of_id' => $originalId,
                ]);
                if ($originalId !== null) {
                    $original = $register->movements()->whereNull('reversal_of_id')->find($originalId);
                    if (! $original || $register->movements()->where('reversal_of_id', $originalId)->exists()) {
                        throw ValidationException::withMessages(['movimiento' => 'Selecciona un movimiento vigente del turno actual.']);
                    }
                    $entry->fill($original->only('type', 'method', 'amount_cents', 'concept'));
                } else {
                    $entry->fill([
                        'type' => $data['type'],
                        'method' => $data['method'],
                        'amount_cents' => Decimal::hundredths($data['amount']),
                        'concept' => $data['concept'],
                    ]);
                }

                $entry->save();
                $totals = CashRegisterTotals::for($register);
                foreach (['efectivo' => 'expected_cash_cents', 'tarjeta' => 'card_balance_cents'] as $method => $key) {
                    if ($entry->delta($method) < 0 && $totals[$key] < 0) {
                        throw ValidationException::withMessages(['amount' => "Saldo de {$method} insuficiente en este turno."]);
                    }
                    if (abs($totals[$key]) > Decimal::MAX_AMOUNT) {
                        throw ValidationException::withMessages(['amount' => 'El saldo excedería el límite permitido.']);
                    }
                }
                $register->update(['expected_amount' => $totals['expected_cash']]);
            });
        } catch (UniqueConstraintViolationException $exception) {
            // También cubre reenvíos que cruzan el cambio de turno.
            if (CashMovement::where('request_key', strtolower($data['request_key']))->exists()) {
                $this->duplicate();
            }
            throw $exception;
        }
    }

    private function duplicate(): never
    {
        throw ValidationException::withMessages(['request_key' => 'Este movimiento ya se registró. Revisa el historial del turno.']);
    }
}

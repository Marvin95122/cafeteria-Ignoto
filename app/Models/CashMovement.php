<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class CashMovement extends Model
{
    use UsesUtcTimestamps;

    public const UPDATED_AT = null;

    protected $fillable = [
        'user_id', 'request_key', 'type', 'method', 'amount_cents', 'concept', 'reason', 'reversal_of_id',
    ];

    protected $casts = ['amount_cents' => 'integer'];

    protected static function booted(): void
    {
        $immutable = static fn () => throw new LogicException('Para corregir el movimiento registra su reverso.');
        static::updating($immutable);
        static::deleting($immutable);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function cashRegister(): BelongsTo
    {
        return $this->belongsTo(CashRegister::class);
    }

    public function label(): string
    {
        $destination = $this->method === 'efectivo' ? 'tarjeta' : 'efectivo';
        $label = $this->type === 'traspaso'
            ? "Traspaso de {$this->method} a {$destination}"
            : ucfirst($this->type).' · '.$this->method;

        return $this->reversal_of_id ? "Reverso #{$this->reversal_of_id} · {$label}" : $label;
    }

    // En un traspaso el método identifica el origen y el otro medio recibe el mismo importe.
    public function delta(string $method): int
    {
        $amount = $this->reversal_of_id ? -$this->amount_cents : $this->amount_cents;

        if ($this->method !== $method) {
            return $this->type === 'traspaso' ? $amount : 0;
        }

        return $this->type === 'ingreso' ? $amount : -$amount;
    }
}

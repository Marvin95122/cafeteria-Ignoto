<?php

namespace App\Models;

use Illuminate\Support\Carbon;

/** Las columnas sin zona horaria contienen UTC, igual que en la instalación histórica. */
trait UsesUtcTimestamps
{
    // Las relaciones con withTimestamps() escriben este valor directamente en el pivote.
    public function freshTimestamp()
    {
        return parent::freshTimestamp()->utc();
    }

    public function fromDateTime($value)
    {
        return empty($value) ? $value : parent::asDateTime($value)->copy()->utc()->format($this->getDateFormat());
    }

    protected function asDateTime($value)
    {
        $instant = is_string($value) && ! is_numeric($value)
            ? Carbon::parse($value, 'UTC')
            : parent::asDateTime($value)->copy();

        return $instant->setTimezone(config('app.timezone'));
    }
}

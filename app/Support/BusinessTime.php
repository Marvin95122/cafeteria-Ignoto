<?php

namespace App\Support;

use Carbon\CarbonInterface;

final class BusinessTime
{
    /** Límites locales convertidos individualmente para la consulta, sin cambiar las etiquetas del informe. */
    public static function range(CarbonInterface $start, CarbonInterface $end): array
    {
        return [$start->copy()->utc(), $end->copy()->utc()];
    }

    public static function day(CarbonInterface $date): array
    {
        return self::range($date->copy()->startOfDay(), $date->copy()->endOfDay());
    }
}

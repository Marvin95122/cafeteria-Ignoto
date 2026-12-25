<?php

namespace App\Support;

use Brick\Math\BigDecimal;
use Closure;

final class Decimal
{
    public const MAX_AMOUNT = 9_999_999_999;
    public const MAX_PRICE = 99_999_999;

    public static function hundredths(mixed $value, int $max = self::MAX_AMOUNT): ?int
    {
        if (! is_int($value) && ! is_float($value) && ! is_string($value)) {
            return null;
        }

        if (! preg_match('/\A(?=[0-9.])([0-9]{0,8})(?:\.([0-9]{1,2}))?\z/', (string) $value, $parts)) {
            return null;
        }

        $minor = (int) $parts[1] * 100 + (int) str_pad($parts[2] ?? '', 2, '0');

        return $minor <= $max ? $minor : null;
    }

    public static function format(int $hundredths): string
    {
        $amount = abs($hundredths);

        return ($hundredths < 0 ? '-' : '').sprintf('%d.%02d', intdiv($amount, 100), $amount % 100);
    }

    // Formato de cantidades para vistas y formularios, sin convertir a float ni
    // perder decimales significativos (PostgreSQL conserva la escala de la columna).
    public static function compact(int|float|string $value): string
    {
        $number = (string) BigDecimal::of((string) $value);

        return str_contains($number, '.') ? rtrim(rtrim($number, '0'), '.') : $number;
    }

    public static function rule(int $min = 0, int $max = self::MAX_AMOUNT): Closure
    {
        return static function (string $attribute, mixed $value, Closure $fail) use ($min, $max): void {
            $amount = self::hundredths($value, $max);

            if ($amount === null || $amount < $min) {
                $fail(sprintf('Captura un importe o cantidad entre %s y %s, con hasta dos decimales.',
                    self::format($min), self::format($max)));
            }
        };
    }
}

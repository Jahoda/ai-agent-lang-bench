<?php

namespace App\Money;

/**
 * Converts between decimal strings and integers in minor units (cents, millionths), without
 * floating point.
 */
final class Decimal
{
    public const int CENT_SCALE = 2;
    public const int RATE_SCALE = 6;

    /**
     * @param string $value a validated decimal string such as "-12.5"
     */
    public static function toMinorUnits(string $value, int $scale): int
    {
        $negative = str_starts_with($value, '-');
        [$whole, $fraction] = explode('.', ltrim($value, '-'), 2) + [1 => ''];
        $units = (int) $whole * 10 ** $scale + (int) str_pad($fraction, $scale, '0');

        return $negative ? -$units : $units;
    }

    public static function fromMinorUnits(int $units, int $scale): string
    {
        $factor = 10 ** $scale;
        $absolute = abs($units);

        return \sprintf(
            '%s%d.%s',
            $units < 0 ? '-' : '',
            intdiv($absolute, $factor),
            str_pad((string) ($absolute % $factor), $scale, '0', \STR_PAD_LEFT),
        );
    }

    public static function cents(string $value): int
    {
        return self::toMinorUnits($value, self::CENT_SCALE);
    }

    public static function formatCents(int $cents): string
    {
        return self::fromMinorUnits($cents, self::CENT_SCALE);
    }

    public static function micros(string $value): int
    {
        return self::toMinorUnits($value, self::RATE_SCALE);
    }

    public static function formatMicros(int $micros): string
    {
        return self::fromMinorUnits($micros, self::RATE_SCALE);
    }
}

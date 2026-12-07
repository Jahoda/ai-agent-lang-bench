<?php

namespace App\Support;

/**
 * Exact fixed-point helpers: amounts are integer cents, rates integer micros.
 */
final class Money
{
    public const AMOUNT_PATTERN = '/^-?[0-9]+(\.[0-9]{1,2})?$/D';

    public const RATE_PATTERN = '/^[0-9]+(\.[0-9]{1,6})?$/D';

    /**
     * Parse a validated amount string ("-12.5") into cents (-1250).
     */
    public static function parseAmount(string $amount): int
    {
        return self::parseFixed($amount, 2);
    }

    /**
     * Parse a validated rate string ("25.31") into micros (25310000).
     */
    public static function parseRate(string $rate): int
    {
        return self::parseFixed($rate, 6);
    }

    public static function formatAmount(int $cents): string
    {
        return self::formatFixed($cents, 2);
    }

    public static function formatRate(int $micros): string
    {
        return self::formatFixed($micros, 6);
    }

    /**
     * Divide two integers, rounding half away from zero.
     */
    public static function divRound(int $numerator, int $denominator): int
    {
        $sign = ($numerator < 0) !== ($denominator < 0) ? -1 : 1;
        $n = abs($numerator);
        $d = abs($denominator);

        return $sign * intdiv(2 * $n + $d, 2 * $d);
    }

    private static function parseFixed(string $value, int $scale): int
    {
        $negative = str_starts_with($value, '-');
        [$whole, $fraction] = array_pad(explode('.', ltrim($value, '-'), 2), 2, '');

        $units = (int) $whole * 10 ** $scale + (int) str_pad($fraction, $scale, '0');

        return $negative ? -$units : $units;
    }

    private static function formatFixed(int $units, int $scale): string
    {
        $factor = 10 ** $scale;
        $abs = abs($units);

        return sprintf('%s%d.%0'.$scale.'d', $units < 0 ? '-' : '', intdiv($abs, $factor), $abs % $factor);
    }
}

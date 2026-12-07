<?php

declare(strict_types=1);

namespace Ledger\Domain;

/**
 * Exact money arithmetic. Amounts are integer cents; rates are integer millionths
 * ("micro" units) kept as decimal strings so they are never limited by integer size.
 */
final class Money
{
    public const string BASE_CURRENCY = 'CZK';

    private const string MICRO = '1000000';

    /**
     * Parses an amount string ("-12.5") into cents, or null when malformed or out of range.
     */
    public static function parseAmount(string $value): ?int
    {
        if (preg_match('/^(-?)([0-9]+)(?:\.([0-9]{1,2}))?$/D', $value, $m) !== 1) {
            return null;
        }
        $digits = ltrim($m[2] . str_pad($m[3] ?? '', 2, '0'), '0');
        if ($digits === '') {
            return 0;
        }
        // Keep well inside the 64-bit range so sums cannot overflow.
        if (strlen($digits) > 15) {
            return null;
        }
        $cents = (int) $digits;
        return $m[1] === '-' ? -$cents : $cents;
    }

    public static function formatCents(int $cents): string
    {
        $abs = abs($cents);
        return sprintf('%s%d.%02d', $cents < 0 ? '-' : '', intdiv($abs, 100), $abs % 100);
    }

    /**
     * Parses a rate string ("25.31") into micro units, or null when malformed or not positive.
     */
    public static function parseRate(string $value): ?string
    {
        if (preg_match('/^([0-9]+)(?:\.([0-9]{1,6}))?$/D', $value, $m) !== 1) {
            return null;
        }
        $micro = ltrim($m[1] . str_pad($m[2] ?? '', 6, '0'), '0');
        return $micro === '' ? null : $micro;
    }

    public static function formatRate(string $micro): string
    {
        $micro = str_pad($micro, 7, '0', STR_PAD_LEFT);
        return substr($micro, 0, -6) . '.' . substr($micro, -6);
    }

    /**
     * Converts cents of a currency with the given rate into CZK cents.
     */
    public static function toBase(int $cents, string $rateMicro): int
    {
        return self::divideRounded(bcmul((string) $cents, $rateMicro), self::MICRO);
    }

    /**
     * Converts CZK cents into cents of a currency with the given rate.
     */
    public static function fromBase(int $cents, string $rateMicro): int
    {
        return self::divideRounded(bcmul((string) $cents, self::MICRO), $rateMicro);
    }

    /**
     * Integer division rounded half away from zero. The divisor must be positive.
     */
    private static function divideRounded(string $dividend, string $divisor): int
    {
        $quotient = bcdiv($dividend, $divisor, 0);
        $remainder = bcsub($dividend, bcmul($quotient, $divisor));
        $twiceRemainder = bcmul($remainder, '2');
        if (bccomp($twiceRemainder, $divisor) >= 0) {
            $quotient = bcadd($quotient, '1');
        } elseif (bccomp($twiceRemainder, '-' . $divisor) < 0) {
            $quotient = bcsub($quotient, '1');
        }
        return (int) $quotient;
    }
}

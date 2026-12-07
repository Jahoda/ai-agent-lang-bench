<?php

namespace App\Money;

/**
 * Converts amounts through the base currency, rounding half away from zero at each step.
 * The products of cents and rates can exceed 64 bits, so the arithmetic uses bcmath.
 */
final class CurrencyConverter
{
    public const string BASE_CURRENCY = 'CZK';

    private const string MICROS = '1000000';

    /**
     * @param array<string, int> $rates CZK per unit of each currency, in millionths
     */
    public function __construct(private readonly array $rates)
    {
    }

    public function convert(int $cents, string $from, string $to): int
    {
        if ($from === $to) {
            return $cents;
        }

        $base = self::BASE_CURRENCY === $from
            ? $cents
            : $this->round(bcmul((string) $cents, (string) $this->rate($from)), self::MICROS);

        return self::BASE_CURRENCY === $to
            ? $base
            : $this->round(bcmul((string) $base, self::MICROS), (string) $this->rate($to));
    }

    public function toBase(int $cents, string $from): int
    {
        return $this->convert($cents, $from, self::BASE_CURRENCY);
    }

    private function rate(string $currency): int
    {
        return $this->rates[$currency] ?? throw new \LogicException(\sprintf('No rate for "%s".', $currency));
    }

    private function round(string $dividend, string $divisor): int
    {
        // Truncating to one extra digit is enough: the exact quotient is at least .5 away from
        // zero exactly when the truncated quotient is.
        return (int) bcround(bcdiv($dividend, $divisor, 1), 0, \RoundingMode::HalfAwayFromZero);
    }
}

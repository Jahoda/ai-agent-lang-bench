<?php

declare(strict_types=1);

namespace Ledger\Domain;

use DomainException;

/**
 * Converts amounts between currencies using one user's rates (CZK per unit).
 */
final class CurrencyConverter
{
    /**
     * @param array<string, string> $rates currency => rate in micro units
     */
    public function __construct(private readonly array $rates)
    {
    }

    public function hasRate(string $currency): bool
    {
        return $currency === Money::BASE_CURRENCY || isset($this->rates[$currency]);
    }

    public function convert(int $cents, string $from, string $to): int
    {
        if ($from === $to) {
            return $cents;
        }
        $base = $from === Money::BASE_CURRENCY ? $cents : Money::toBase($cents, $this->rate($from));
        return $to === Money::BASE_CURRENCY ? $base : Money::fromBase($base, $this->rate($to));
    }

    private function rate(string $currency): string
    {
        return $this->rates[$currency] ?? throw new DomainException("No rate for {$currency}");
    }
}

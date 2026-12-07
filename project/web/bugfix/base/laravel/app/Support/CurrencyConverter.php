<?php

namespace App\Support;

use App\Models\User;
use InvalidArgumentException;

/**
 * Converts cent amounts between currencies using one user's rates (CZK per unit).
 */
final class CurrencyConverter
{
    public const BASE = 'CZK';

    private const MICROS = 1_000_000;

    /**
     * @param  array<string, int>  $rates  currency => micros
     */
    public function __construct(private readonly array $rates) {}

    public static function forUser(User $user): self
    {
        return new self($user->rates()->pluck('micros', 'currency')->map(fn ($m) => (int) $m)->all());
    }

    public function supports(string $currency): bool
    {
        return $currency === self::BASE || isset($this->rates[$currency]);
    }

    public function convert(int $cents, string $from, string $to): int
    {
        if ($from === $to) {
            return $cents;
        }

        $base = $from === self::BASE
            ? $cents
            : Money::divRound($cents * $this->rate($from), self::MICROS);

        return $to === self::BASE
            ? $base
            : Money::divRound($base * self::MICROS, $this->rate($to));
    }

    private function rate(string $currency): int
    {
        return $this->rates[$currency]
            ?? throw new InvalidArgumentException("No rate for {$currency}.");
    }
}

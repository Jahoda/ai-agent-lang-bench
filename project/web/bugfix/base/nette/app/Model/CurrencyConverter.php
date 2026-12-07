<?php declare(strict_types=1);

namespace App\Model;


final class CurrencyConverter
{
	public function __construct(
		private readonly RateRepository $rates,
	) {
	}


	public function hasRate(int $userId, string $currency): bool
	{
		return $this->rates->find($userId, $currency) !== null;
	}


	/**
	 * Converts cents between currencies via CZK, rounding every step half away from zero.
	 */
	public function convert(int $userId, int $cents, string $from, string $to): int
	{
		if ($from === $to) {
			return $cents;
		}

		if ($from !== Money::BaseCurrency) {
			$cents = Money::toBase($cents, $this->getRate($userId, $from));
		}

		return $to === Money::BaseCurrency
			? $cents
			: Money::fromBase($cents, $this->getRate($userId, $to));
	}


	private function getRate(int $userId, string $currency): int
	{
		return $this->rates->find($userId, $currency)
			?? throw new \LogicException("Missing rate for $currency.");
	}
}

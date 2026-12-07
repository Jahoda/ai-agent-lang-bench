<?php declare(strict_types=1);

namespace App\Model;

use Nette\Database\Explorer;


/**
 * Exchange rates of a user, in millionths of CZK per one unit of the currency.
 */
final class RateRepository
{
	public function __construct(
		private readonly Explorer $database,
	) {
	}


	/** @return array<string, int> currency => rate, sorted by currency */
	public function findAll(int $userId): array
	{
		return $this->database->table('rate')
			->where('user_id', $userId)
			->order('currency')
			->fetchPairs('currency', 'rate');
	}


	/** Returns the rate of the currency; CZK always has rate 1. */
	public function find(int $userId, string $currency): ?int
	{
		if ($currency === Money::BaseCurrency) {
			return Money::RateScale;
		}

		$row = $this->database->table('rate')
			->where('user_id', $userId)
			->where('currency', $currency)
			->fetch();
		return $row?->rate;
	}


	public function save(int $userId, string $currency, int $rate): void
	{
		$this->database->query(
			'INSERT INTO rate', ['user_id' => $userId, 'currency' => $currency, 'rate' => $rate],
			'ON CONFLICT (user_id, currency) DO UPDATE SET rate = excluded.rate',
		);
	}
}

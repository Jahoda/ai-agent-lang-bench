<?php declare(strict_types=1);

namespace App\Model;

use Nette\Database\Explorer;
use Nette\Database\Table\ActiveRow;


final class AccountRepository
{
	public function __construct(
		private readonly Explorer $database,
	) {
	}


	/** @return list<ActiveRow> sorted by name */
	public function findAll(int $userId): array
	{
		return array_values($this->database->table('account')
			->where('user_id', $userId)
			->order('name')
			->fetchAll());
	}


	public function findByName(int $userId, string $name): ?ActiveRow
	{
		return $this->database->table('account')
			->where('user_id', $userId)
			->where('name', $name)
			->fetch();
	}


	public function create(int $userId, string $name, string $currency): ActiveRow
	{
		return $this->database->table('account')->insert([
			'user_id' => $userId,
			'name' => $name,
			'currency' => $currency,
		]);
	}


	/** Balance in cents of the account's currency. */
	public function getBalance(ActiveRow $account): int
	{
		return (int) $this->database->table('entry')
			->where('account_id', $account->id)
			->sum('amount');
	}
}

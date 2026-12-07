<?php declare(strict_types=1);

namespace App\Model;

use Nette\Database\Explorer;
use Nette\Database\Table\ActiveRow;
use Nette\Database\Table\Selection;


/**
 * Transactions are stored in the table `entry` (TRANSACTION is an SQL keyword).
 */
final class TransactionRepository
{
	public const string TransferCategory = 'transfer';


	public function __construct(
		private readonly Explorer $database,
	) {
	}


	public function add(
		ActiveRow $account,
		string $date,
		int $amount,
		string $category,
		string $note,
		?int $linkedId = null,
	): ActiveRow
	{
		return $this->database->table('entry')->insert([
			'account_id' => $account->id,
			'date' => $date,
			'amount' => $amount,
			'category' => $category,
			'note' => $note,
			'linked_id' => $linkedId,
		]);
	}


	public function find(int $userId, int $id): ?ActiveRow
	{
		return $this->database->table('entry')
			->where('account.user_id', $userId)
			->where('entry.id', $id)
			->fetch();
	}


	/**
	 * @param array{from?: ?string, to?: ?string, category?: ?string} $filter
	 * @return array{list<ActiveRow>, int} page of transactions and the total count of matching ones
	 */
	public function search(ActiveRow $account, array $filter, int $page, int $perPage): array
	{
		$selection = $this->database->table('entry')->where('account_id', $account->id);
		if (isset($filter['from'])) {
			$selection->where('date >= ?', $filter['from']);
		}
		if (isset($filter['to'])) {
			$selection->where('date <= ?', $filter['to']);
		}
		if (isset($filter['category'])) {
			$selection->where('category', $filter['category']);
		}

		$total = (clone $selection)->count('*');
		if ($page - 1 >= intdiv($total, $perPage) + 1) {
			return [[], $total];
		}

		$rows = $selection
			->order('date, id')
			->limit($perPage, ($page - 1) * $perPage)
			->fetchAll();

		return [array_values($rows), $total];
	}


	/** All user's transactions dated in the month (YYYY-MM). */
	public function findInMonth(int $userId, string $month): Selection
	{
		return $this->database->table('entry')
			->where('account.user_id', $userId)
			->where('date LIKE ?', $month . '-%');
	}


	/** Deletes the transaction together with the other leg of a transfer. */
	public function delete(ActiveRow $transaction): void
	{
		$this->database->table('entry')
			->where('id', array_filter([$transaction->id, $transaction->linked_id]))
			->delete();
	}


	public function link(ActiveRow $transaction, int $linkedId): void
	{
		$transaction->update(['linked_id' => $linkedId]);
	}
}

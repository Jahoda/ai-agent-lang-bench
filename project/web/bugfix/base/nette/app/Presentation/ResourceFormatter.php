<?php declare(strict_types=1);

namespace App\Presentation;

use App\Model\Money;
use Nette;
use Nette\Database\Table\ActiveRow;


/**
 * Converts database rows to JSON API resources.
 */
final class ResourceFormatter
{
	use Nette\StaticClass;

	/** @return array<string, mixed> */
	public static function user(ActiveRow $user): array
	{
		return ['id' => $user->id, 'email' => $user->email];
	}


	/** @return array<string, mixed> */
	public static function account(ActiveRow $account, int $balance): array
	{
		return [
			'name' => $account->name,
			'currency' => $account->currency,
			'balance' => Money::formatAmount($balance),
		];
	}


	/** @return array<string, mixed> */
	public static function transaction(ActiveRow $transaction): array
	{
		return [
			'id' => $transaction->id,
			'account' => $transaction->account->name,
			'date' => $transaction->date,
			'amount' => Money::formatAmount($transaction->amount),
			'category' => $transaction->category,
			'note' => $transaction->note,
			'linked_id' => $transaction->linked_id,
		];
	}
}

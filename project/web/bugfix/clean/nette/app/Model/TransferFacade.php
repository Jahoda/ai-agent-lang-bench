<?php declare(strict_types=1);

namespace App\Model;

use Nette\Database\Explorer;
use Nette\Database\Table\ActiveRow;


final class TransferFacade
{
	public function __construct(
		private readonly Explorer $database,
		private readonly TransactionRepository $transactions,
		private readonly CurrencyConverter $converter,
	) {
	}


	/**
	 * Moves a positive amount (in cents of the source account currency) between accounts.
	 * @return array{ActiveRow, ActiveRow} the outgoing and incoming legs
	 */
	public function transfer(ActiveRow $from, ActiveRow $to, string $date, int $amount): array
	{
		$converted = $this->converter->convert($from->user_id, $amount, $from->currency, $to->currency);

		return $this->database->transaction(function () use ($from, $to, $date, $amount, $converted): array {
			$out = $this->transactions->add($from, $date, -$amount, TransactionRepository::TransferCategory, 'to ' . $to->name);
			$in = $this->transactions->add($to, $date, $converted, TransactionRepository::TransferCategory, 'from ' . $from->name, $out->id);
			$this->transactions->link($out, $in->id);
			return [$out, $in];
		});
	}
}

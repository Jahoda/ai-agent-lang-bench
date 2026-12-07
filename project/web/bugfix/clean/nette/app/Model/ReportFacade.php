<?php declare(strict_types=1);

namespace App\Model;


final class ReportFacade
{
	public function __construct(
		private readonly TransactionRepository $transactions,
		private readonly CurrencyConverter $converter,
	) {
	}


	/**
	 * Monthly income and expense per category in CZK cents, transfers excluded.
	 * @return array{categories: list<array{category: string, income: int, expense: int, net: int}>, total: array{income: int, expense: int, net: int}}
	 */
	public function monthly(int $userId, string $month): array
	{
		$categories = [];
		$total = ['income' => 0, 'expense' => 0, 'net' => 0];

		$rows = $this->transactions->findInMonth($userId, $month)
			->where('category != ?', TransactionRepository::TransferCategory);

		foreach ($rows as $row) {
			$amount = $this->converter->convert($userId, $row->amount, $row->account->currency, Money::BaseCurrency);
			$key = $amount > 0 ? 'income' : 'expense';
			$categories[$row->category] ??= ['category' => $row->category, 'income' => 0, 'expense' => 0, 'net' => 0];
			$categories[$row->category][$key] += $amount;
			$categories[$row->category]['net'] += $amount;
			$total[$key] += $amount;
			$total['net'] += $amount;
		}

		usort($categories, fn(array $a, array $b) => [$a['net'], $a['category']] <=> [$b['net'], $b['category']]);

		return ['categories' => $categories, 'total' => $total];
	}
}

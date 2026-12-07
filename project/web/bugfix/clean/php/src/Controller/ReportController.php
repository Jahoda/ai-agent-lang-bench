<?php

declare(strict_types=1);

namespace Ledger\Controller;

use Ledger\Domain\Money;
use Ledger\Domain\Rules;
use Ledger\Domain\Validation;
use Ledger\Http\Auth;
use Ledger\Http\Request;
use Ledger\Http\Response;
use Ledger\Repository\RateRepository;
use Ledger\Repository\TransactionRepository;

final class ReportController
{
    public function __construct(
        private readonly RateRepository $rates,
        private readonly TransactionRepository $transactions,
    ) {
    }

    public function monthly(Request $request, array $params, Auth $auth): Response
    {
        $month = $params['month'];
        (new Validation())->check('month', Rules::month($month))->assertValid();

        $converter = $this->rates->converter($auth->userId);

        /** @var array<string, array{income: int, expense: int}> $byCategory */
        $byCategory = [];
        foreach ($this->transactions->forMonth($auth->userId, $month) as $transaction) {
            $cents = $converter->convert($transaction['cents'], $transaction['currency'], Money::BASE_CURRENCY);
            $bucket = $cents > 0 ? 'income' : 'expense';
            $byCategory[$transaction['category']] ??= ['income' => 0, 'expense' => 0];
            $byCategory[$transaction['category']][$bucket] += $cents;
        }

        $categories = [];
        $totalIncome = 0;
        $totalExpense = 0;
        foreach ($byCategory as $category => $sums) {
            $categories[] = ['category' => (string) $category] + $sums + ['net' => $sums['income'] + $sums['expense']];
            $totalIncome += $sums['income'];
            $totalExpense += $sums['expense'];
        }
        usort($categories, static fn (array $a, array $b): int =>
            [$a['net'], $a['category']] <=> [$b['net'], $b['category']]);

        return Response::json([
            'month' => $month,
            'currency' => Money::BASE_CURRENCY,
            'categories' => array_map(static fn (array $c): array => [
                'category' => $c['category'],
                'income' => Money::formatCents($c['income']),
                'expense' => Money::formatCents($c['expense']),
                'net' => Money::formatCents($c['net']),
            ], $categories),
            'total' => [
                'income' => Money::formatCents($totalIncome),
                'expense' => Money::formatCents($totalExpense),
                'net' => Money::formatCents($totalIncome + $totalExpense),
            ],
        ]);
    }
}

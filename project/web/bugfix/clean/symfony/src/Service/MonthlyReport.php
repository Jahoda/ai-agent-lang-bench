<?php

namespace App\Service;

use App\Entity\User;
use App\Money\CurrencyConverter;
use App\Money\Decimal;
use App\Repository\ExchangeRateRepository;
use App\Repository\TransactionRepository;

/**
 * Sums the income and expenses of a month per category, in the base currency.
 */
final readonly class MonthlyReport
{
    public function __construct(
        private TransactionRepository $transactions,
        private ExchangeRateRepository $rates,
    ) {
    }

    /**
     * @param string $month a validated "YYYY-MM" value
     */
    public function build(User $user, string $month): array
    {
        $first = new \DateTimeImmutable($month.'-01');
        $converter = $this->rates->converterFor($user);

        $categories = [];
        foreach ($this->transactions->findForReport($user, $first, $first->modify('last day of this month')) as $transaction) {
            $cents = $converter->toBase($transaction->getAmountCents(), $transaction->getAccount()->getCurrency());
            $category = $transaction->getCategory();
            $categories[$category] ??= ['income' => 0, 'expense' => 0];
            $categories[$category][$cents > 0 ? 'income' : 'expense'] += $cents;
        }

        uksort($categories, static fn (string $a, string $b) => [array_sum($categories[$a]), $a] <=> [array_sum($categories[$b]), $b]);

        $rows = [];
        $sum = ['income' => 0, 'expense' => 0];
        foreach ($categories as $category => $totals) {
            $rows[] = ['category' => $category, ...$this->format($totals)];
            $sum['income'] += $totals['income'];
            $sum['expense'] += $totals['expense'];
        }

        return [
            'month' => $month,
            'currency' => CurrencyConverter::BASE_CURRENCY,
            'categories' => $rows,
            'total' => $this->format($sum),
        ];
    }

    /**
     * @param array{income: int, expense: int} $totals
     */
    private function format(array $totals): array
    {
        return [
            'income' => Decimal::formatCents($totals['income']),
            'expense' => Decimal::formatCents($totals['expense']),
            'net' => Decimal::formatCents($totals['income'] + $totals['expense']),
        ];
    }
}

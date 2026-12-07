<?php

namespace App\Http\Controllers;

use App\Http\Requests\ShowReportRequest;
use App\Models\Transaction;
use App\Support\CurrencyConverter;
use App\Support\Money;
use Illuminate\Http\JsonResponse;

class ReportController extends Controller
{
    public function show(ShowReportRequest $request): JsonResponse
    {
        $month = $request->month();
        $converter = CurrencyConverter::forUser($request->user());

        $transactions = Transaction::ownedBy($request->user())
            ->with('account:id,currency')
            ->where('category', '!=', Transaction::CATEGORY_TRANSFER)
            ->whereBetween('date', ["{$month}-01", "{$month}-31"])
            ->get();

        $categories = $transactions
            ->groupBy('category')
            ->map(function ($items, string $category) use ($converter) {
                $amounts = $items->map(fn (Transaction $t) => $converter->convert($t->amount, $t->account->currency, CurrencyConverter::BASE));

                return [
                    'category' => $category,
                    'income' => $amounts->filter(fn (int $a) => $a > 0)->sum(),
                    'expense' => $amounts->filter(fn (int $a) => $a < 0)->sum(),
                ];
            })
            ->map(fn (array $row) => [...$row, 'net' => $row['income'] + $row['expense']])
            ->sortBy([['net', 'asc'], ['category', 'asc']])
            ->values();

        return response()->json([
            'month' => $month,
            'currency' => CurrencyConverter::BASE,
            'categories' => $categories->map(fn (array $row) => [
                'category' => $row['category'],
                ...$this->totals($row['income'], $row['expense']),
            ]),
            'total' => $this->totals($categories->sum('income'), $categories->sum('expense')),
        ]);
    }

    /**
     * @return array{income: string, expense: string, net: string}
     */
    private function totals(int $income, int $expense): array
    {
        return [
            'income' => Money::formatAmount($income),
            'expense' => Money::formatAmount($expense),
            'net' => Money::formatAmount($income + $expense),
        ];
    }
}

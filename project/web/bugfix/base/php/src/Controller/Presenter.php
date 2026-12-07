<?php

declare(strict_types=1);

namespace Ledger\Controller;

use Ledger\Domain\Money;

/**
 * Converts stored records into their JSON representations.
 */
final class Presenter
{
    /**
     * @param array{name: string, currency: string, balance: int} $account
     * @return array<string, mixed>
     */
    public static function account(array $account): array
    {
        return [
            'name' => $account['name'],
            'currency' => $account['currency'],
            'balance' => Money::formatCents($account['balance']),
        ];
    }

    /**
     * @param array{id: int, account: string, date: string, cents: int, category: string,
     *     note: string, linked_id: ?int} $transaction
     * @return array<string, mixed>
     */
    public static function transaction(array $transaction): array
    {
        return [
            'id' => $transaction['id'],
            'account' => $transaction['account'],
            'date' => $transaction['date'],
            'amount' => Money::formatCents($transaction['cents']),
            'category' => $transaction['category'],
            'note' => $transaction['note'],
            'linked_id' => $transaction['linked_id'],
        ];
    }
}

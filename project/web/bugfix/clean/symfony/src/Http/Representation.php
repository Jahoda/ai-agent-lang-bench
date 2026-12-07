<?php

namespace App\Http;

use App\Entity\Account;
use App\Entity\ExchangeRate;
use App\Entity\Transaction;
use App\Entity\User;
use App\Money\Decimal;

/**
 * JSON representations of the resources.
 */
final class Representation
{
    public static function user(User $user): array
    {
        return ['id' => $user->getId(), 'email' => $user->getEmail()];
    }

    public static function rate(ExchangeRate $rate): array
    {
        return ['currency' => $rate->getCurrency(), 'rate' => Decimal::formatMicros($rate->getMicros())];
    }

    public static function account(Account $account, int $balanceCents): array
    {
        return [
            'name' => $account->getName(),
            'currency' => $account->getCurrency(),
            'balance' => Decimal::formatCents($balanceCents),
        ];
    }

    public static function transaction(Transaction $transaction): array
    {
        return [
            'id' => $transaction->getId(),
            'account' => $transaction->getAccount()->getName(),
            'date' => $transaction->getDate()->format('Y-m-d'),
            'amount' => Decimal::formatCents($transaction->getAmountCents()),
            'category' => $transaction->getCategory(),
            'note' => $transaction->getNote(),
            'linked_id' => $transaction->getLinkedId(),
        ];
    }
}

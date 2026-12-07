<?php

declare(strict_types=1);

namespace Ledger\Repository;

use Ledger\Domain\CurrencyConverter;
use PDO;

final class RateRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @return array<string, string> currency => rate in micro units, sorted by currency */
    public function all(int $userId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT currency, rate_micro FROM rates WHERE user_id = ? ORDER BY currency',
        );
        $stmt->execute([$userId]);
        return $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
    }

    public function converter(int $userId): CurrencyConverter
    {
        return new CurrencyConverter($this->all($userId));
    }

    public function set(int $userId, string $currency, string $rateMicro): void
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO rates (user_id, currency, rate_micro) VALUES (?, ?, ?)
             ON CONFLICT (user_id, currency) DO UPDATE SET rate_micro = excluded.rate_micro',
        );
        $stmt->execute([$userId, $currency, $rateMicro]);
    }
}

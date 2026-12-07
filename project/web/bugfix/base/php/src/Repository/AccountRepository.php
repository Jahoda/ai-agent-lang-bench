<?php

declare(strict_types=1);

namespace Ledger\Repository;

use PDO;

/**
 * @phpstan-type Account array{id: int, name: string, currency: string, balance: int}
 */
final class AccountRepository
{
    private const string SELECT = <<<'SQL'
        SELECT a.id, a.name, a.currency, COALESCE(SUM(t.cents), 0) AS balance
        FROM accounts a
        LEFT JOIN transactions t ON t.account_id = a.id
        SQL;

    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @return Account|null */
    public function findByName(int $userId, string $name): ?array
    {
        $stmt = $this->pdo->prepare(self::SELECT . ' WHERE a.user_id = ? AND a.name = ? GROUP BY a.id');
        $stmt->execute([$userId, $name]);
        $row = $stmt->fetch();
        return $row ? self::hydrate($row) : null;
    }

    /** @return list<Account> sorted by name */
    public function all(int $userId): array
    {
        $stmt = $this->pdo->prepare(self::SELECT . ' WHERE a.user_id = ? GROUP BY a.id ORDER BY a.name');
        $stmt->execute([$userId]);
        return array_map(self::hydrate(...), $stmt->fetchAll());
    }

    public function create(int $userId, string $name, string $currency): void
    {
        $stmt = $this->pdo->prepare('INSERT INTO accounts (user_id, name, currency) VALUES (?, ?, ?)');
        $stmt->execute([$userId, $name, $currency]);
    }

    /**
     * @param array<string, mixed> $row
     * @return Account
     */
    private static function hydrate(array $row): array
    {
        return [
            'id' => (int) $row['id'],
            'name' => (string) $row['name'],
            'currency' => (string) $row['currency'],
            'balance' => (int) $row['balance'],
        ];
    }
}

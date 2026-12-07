<?php

declare(strict_types=1);

namespace Ledger\Repository;

use PDO;

/**
 * @phpstan-type Transaction array{id: int, account: string, currency: string, date: string,
 *     cents: int, category: string, note: string, linked_id: ?int}
 */
final class TransactionRepository
{
    private const string SELECT = <<<'SQL'
        SELECT t.id, a.name AS account, a.currency, t.date, t.cents, t.category, t.note, t.linked_id
        FROM transactions t
        JOIN accounts a ON a.id = t.account_id
        SQL;

    public function __construct(private readonly PDO $pdo)
    {
    }

    public function create(int $accountId, string $date, int $cents, string $category, string $note): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO transactions (account_id, date, cents, category, note) VALUES (?, ?, ?, ?, ?)',
        );
        $stmt->execute([$accountId, $date, $cents, $category, $note]);
        return (int) $this->pdo->lastInsertId();
    }

    public function link(int $id, int $linkedId): void
    {
        $this->pdo->prepare('UPDATE transactions SET linked_id = ? WHERE id = ?')->execute([$linkedId, $id]);
    }

    /** @return Transaction|null */
    public function find(int $userId, int $id): ?array
    {
        $stmt = $this->pdo->prepare(self::SELECT . ' WHERE a.user_id = ? AND t.id = ?');
        $stmt->execute([$userId, $id]);
        $row = $stmt->fetch();
        return $row ? self::hydrate($row) : null;
    }

    public function delete(int $id): void
    {
        $this->pdo->prepare('DELETE FROM transactions WHERE id = ?')->execute([$id]);
    }

    /**
     * @param array{from: ?string, to: ?string, category: ?string} $filters
     * @return array{items: list<Transaction>, total: int}
     */
    public function search(int $accountId, array $filters, int $limit, int $offset): array
    {
        $where = ['t.account_id = :account'];
        $params = ['account' => $accountId];
        if ($filters['from'] !== null) {
            $where[] = 't.date >= :from';
            $params['from'] = $filters['from'];
        }
        if ($filters['to'] !== null) {
            $where[] = 't.date <= :to';
            $params['to'] = $filters['to'];
        }
        if ($filters['category'] !== null) {
            $where[] = 't.category = :category';
            $params['category'] = $filters['category'];
        }
        $condition = ' WHERE ' . implode(' AND ', $where);

        $count = $this->pdo->prepare('SELECT COUNT(*) FROM transactions t' . $condition);
        $count->execute($params);
        $total = (int) $count->fetchColumn();

        $stmt = $this->pdo->prepare(
            self::SELECT . $condition . ' ORDER BY t.date, t.id LIMIT :limit OFFSET :offset',
        );
        foreach ($params as $key => $value) {
            $stmt->bindValue($key, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
        $stmt->bindValue('limit', $limit, PDO::PARAM_INT);
        $stmt->bindValue('offset', $offset, PDO::PARAM_INT);
        $stmt->execute();

        return ['items' => array_map(self::hydrate(...), $stmt->fetchAll()), 'total' => $total];
    }

    /**
     * Non-transfer transactions of a user within a month ("YYYY-MM").
     *
     * @return list<Transaction>
     */
    public function forMonth(int $userId, string $month): array
    {
        $stmt = $this->pdo->prepare(
            self::SELECT . " WHERE a.user_id = ? AND t.date LIKE ? AND t.category <> 'transfer'",
        );
        $stmt->execute([$userId, $month . '-%']);
        return array_map(self::hydrate(...), $stmt->fetchAll());
    }

    /**
     * @param array<string, mixed> $row
     * @return Transaction
     */
    private static function hydrate(array $row): array
    {
        return [
            'id' => (int) $row['id'],
            'account' => (string) $row['account'],
            'currency' => (string) $row['currency'],
            'date' => (string) $row['date'],
            'cents' => (int) $row['cents'],
            'category' => (string) $row['category'],
            'note' => (string) $row['note'],
            'linked_id' => $row['linked_id'] === null ? null : (int) $row['linked_id'],
        ];
    }
}

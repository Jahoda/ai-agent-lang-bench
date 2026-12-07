<?php

declare(strict_types=1);

namespace Ledger\Repository;

use PDO;

/**
 * Bearer tokens. Only a SHA-256 hash of each token is stored.
 */
final class TokenRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function issue(int $userId): string
    {
        $token = bin2hex(random_bytes(32));
        $stmt = $this->pdo->prepare('INSERT INTO tokens (token_hash, user_id) VALUES (?, ?)');
        $stmt->execute([self::hash($token), $userId]);
        return $token;
    }

    public function findUserId(string $token): ?int
    {
        $stmt = $this->pdo->prepare('SELECT user_id FROM tokens WHERE token_hash = ?');
        $stmt->execute([self::hash($token)]);
        $userId = $stmt->fetchColumn();
        return $userId === false ? null : (int) $userId;
    }

    public function revoke(string $token): void
    {
        $this->pdo->prepare('DELETE FROM tokens WHERE token_hash = ?')->execute([self::hash($token)]);
    }

    private static function hash(string $token): string
    {
        return hash('sha256', $token);
    }
}

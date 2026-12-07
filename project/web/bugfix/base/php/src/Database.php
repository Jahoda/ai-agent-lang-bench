<?php

declare(strict_types=1);

namespace Ledger;

use PDO;
use RuntimeException;

final class Database
{
    private ?PDO $pdo = null;

    public function __construct(private readonly string $path)
    {
    }

    public static function fromEnvironment(): self
    {
        $path = getenv('LEDGER_DATA_PATH');
        if ($path === false || $path === '') {
            throw new RuntimeException('LEDGER_DATA_PATH is not set');
        }
        return new self($path);
    }

    public function pdo(): PDO
    {
        if ($this->pdo === null) {
            $this->pdo = new PDO('sqlite:' . $this->path, options: [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_STRINGIFY_FETCHES => false,
            ]);
            $this->pdo->exec('PRAGMA foreign_keys = ON');
            $this->pdo->exec('PRAGMA busy_timeout = 5000');
        }
        return $this->pdo;
    }

    /**
     * @template T
     * @param callable(PDO): T $work
     * @return T
     */
    public function transaction(callable $work): mixed
    {
        $pdo = $this->pdo();
        $pdo->exec('BEGIN IMMEDIATE');
        try {
            $result = $work($pdo);
            $pdo->exec('COMMIT');
            return $result;
        } catch (\Throwable $e) {
            $pdo->exec('ROLLBACK');
            throw $e;
        }
    }

    public function migrate(): void
    {
        $this->pdo()->exec(<<<'SQL'
            PRAGMA journal_mode = WAL;

            CREATE TABLE IF NOT EXISTS users (
                id            INTEGER PRIMARY KEY AUTOINCREMENT,
                email         TEXT NOT NULL UNIQUE,
                password_hash TEXT NOT NULL
            );

            CREATE TABLE IF NOT EXISTS tokens (
                token_hash TEXT PRIMARY KEY,
                user_id    INTEGER NOT NULL REFERENCES users(id)
            );

            CREATE TABLE IF NOT EXISTS rates (
                user_id    INTEGER NOT NULL REFERENCES users(id),
                currency   TEXT NOT NULL,
                rate_micro TEXT NOT NULL,
                PRIMARY KEY (user_id, currency)
            );

            CREATE TABLE IF NOT EXISTS accounts (
                id       INTEGER PRIMARY KEY AUTOINCREMENT,
                user_id  INTEGER NOT NULL REFERENCES users(id),
                name     TEXT NOT NULL,
                currency TEXT NOT NULL,
                UNIQUE (user_id, name)
            );

            CREATE TABLE IF NOT EXISTS transactions (
                id         INTEGER PRIMARY KEY AUTOINCREMENT,
                account_id INTEGER NOT NULL REFERENCES accounts(id),
                date       TEXT NOT NULL,
                cents      INTEGER NOT NULL,
                category   TEXT NOT NULL,
                note       TEXT NOT NULL,
                linked_id  INTEGER
            );

            CREATE INDEX IF NOT EXISTS transactions_account_date
                ON transactions (account_id, date, id);
            SQL);
    }
}

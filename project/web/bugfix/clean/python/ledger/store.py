"""SQLite-backed persistence. All methods are scoped to a single user where relevant."""

import hashlib
import hmac
import secrets
import sqlite3
import threading
from collections.abc import Iterator
from contextlib import contextmanager
from dataclasses import dataclass

SCHEMA = """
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
    user_id  INTEGER NOT NULL REFERENCES users(id),
    currency TEXT NOT NULL,
    micros   INTEGER NOT NULL,
    PRIMARY KEY (user_id, currency)
);
CREATE TABLE IF NOT EXISTS accounts (
    user_id  INTEGER NOT NULL REFERENCES users(id),
    name     TEXT NOT NULL,
    currency TEXT NOT NULL,
    PRIMARY KEY (user_id, name)
);
CREATE TABLE IF NOT EXISTS transactions (
    id        INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id   INTEGER NOT NULL REFERENCES users(id),
    account   TEXT NOT NULL,
    date      TEXT NOT NULL,
    cents     INTEGER NOT NULL,
    category  TEXT NOT NULL,
    note      TEXT NOT NULL,
    linked_id INTEGER
);
CREATE INDEX IF NOT EXISTS transactions_by_account
    ON transactions (user_id, account, date, id);
CREATE INDEX IF NOT EXISTS transactions_by_date
    ON transactions (user_id, date);
"""

PBKDF2_ITERATIONS = 200_000


def hash_password(password: str) -> str:
    salt = secrets.token_bytes(16)
    digest = hashlib.pbkdf2_hmac("sha256", password.encode(), salt, PBKDF2_ITERATIONS)
    return f"pbkdf2_sha256${PBKDF2_ITERATIONS}${salt.hex()}${digest.hex()}"


def verify_password(password: str, stored: str) -> bool:
    _, iterations, salt, digest = stored.split("$")
    candidate = hashlib.pbkdf2_hmac("sha256", password.encode(), bytes.fromhex(salt), int(iterations))
    return hmac.compare_digest(candidate.hex(), digest)


_DUMMY_HASH = hash_password(secrets.token_hex(16))


def hash_token(token: str) -> str:
    return hashlib.sha256(token.encode()).hexdigest()


@dataclass(frozen=True)
class User:
    id: int
    email: str


@dataclass(frozen=True)
class Account:
    name: str
    currency: str
    balance: int


@dataclass(frozen=True)
class Transaction:
    id: int
    account: str
    date: str
    cents: int
    category: str
    note: str
    linked_id: int | None


_TX_COLUMNS = "id, account, date, cents, category, note, linked_id"


class Store:
    def __init__(self, path: str):
        self._conn = sqlite3.connect(path, check_same_thread=False, isolation_level=None)
        self._conn.execute("PRAGMA journal_mode=WAL")
        self._conn.execute("PRAGMA foreign_keys=ON")
        self._conn.executescript(SCHEMA)
        self._lock = threading.RLock()

    def close(self) -> None:
        self._conn.close()

    @contextmanager
    def transaction(self) -> Iterator[None]:
        """Serialise access and run the block atomically."""
        with self._lock:
            self._conn.execute("BEGIN IMMEDIATE")
            try:
                yield
            except BaseException:
                self._conn.execute("ROLLBACK")
                raise
            self._conn.execute("COMMIT")

    def _one(self, sql: str, *params):
        return self._conn.execute(sql, params).fetchone()

    def _all(self, sql: str, *params):
        return self._conn.execute(sql, params).fetchall()

    # Users and tokens

    def email_taken(self, email: str) -> bool:
        return self._one("SELECT 1 FROM users WHERE email = ?", email) is not None

    def create_user(self, email: str, password: str) -> User:
        cur = self._conn.execute("INSERT INTO users (email, password_hash) VALUES (?, ?)",
                                 (email, hash_password(password)))
        return User(cur.lastrowid, email)

    def authenticate(self, email: str, password: str) -> User | None:
        row = self._one("SELECT id, email, password_hash FROM users WHERE email = ?", email.lower())
        if row is None:
            verify_password(password, _DUMMY_HASH)  # keep timing similar for unknown emails
            return None
        return User(row[0], row[1]) if verify_password(password, row[2]) else None

    def create_token(self, user_id: int) -> str:
        token = secrets.token_urlsafe(32)
        self._conn.execute("INSERT INTO tokens (token_hash, user_id) VALUES (?, ?)",
                           (hash_token(token), user_id))
        return token

    def user_for_token(self, token: str) -> User | None:
        row = self._one("SELECT u.id, u.email FROM tokens t JOIN users u ON u.id = t.user_id "
                        "WHERE t.token_hash = ?", hash_token(token))
        return User(*row) if row else None

    def revoke_token(self, token: str) -> None:
        self._conn.execute("DELETE FROM tokens WHERE token_hash = ?", (hash_token(token),))

    # Rates

    def set_rate(self, user_id: int, currency: str, micros: int) -> None:
        self._conn.execute(
            "INSERT INTO rates (user_id, currency, micros) VALUES (?, ?, ?) "
            "ON CONFLICT (user_id, currency) DO UPDATE SET micros = excluded.micros",
            (user_id, currency, micros))

    def rates(self, user_id: int) -> dict[str, int]:
        rows = self._all("SELECT currency, micros FROM rates WHERE user_id = ? ORDER BY currency", user_id)
        return dict(rows)

    # Accounts

    def create_account(self, user_id: int, name: str, currency: str) -> Account:
        self._conn.execute("INSERT INTO accounts (user_id, name, currency) VALUES (?, ?, ?)",
                           (user_id, name, currency))
        return Account(name, currency, 0)

    def accounts(self, user_id: int) -> list[Account]:
        rows = self._all(
            "SELECT a.name, a.currency, COALESCE(SUM(t.cents), 0) FROM accounts a "
            "LEFT JOIN transactions t ON t.user_id = a.user_id AND t.account = a.name "
            "WHERE a.user_id = ? GROUP BY a.name, a.currency ORDER BY a.name", user_id)
        return [Account(*row) for row in rows]

    def account(self, user_id: int, name: str) -> Account | None:
        row = self._one(
            "SELECT a.name, a.currency, COALESCE(SUM(t.cents), 0) FROM accounts a "
            "LEFT JOIN transactions t ON t.user_id = a.user_id AND t.account = a.name "
            "WHERE a.user_id = ? AND a.name = ? GROUP BY a.name, a.currency", user_id, name)
        return Account(*row) if row else None

    # Transactions

    def add_transaction(self, user_id: int, account: str, date: str, cents: int, category: str,
                        note: str, linked_id: int | None = None) -> Transaction:
        cur = self._conn.execute(
            "INSERT INTO transactions (user_id, account, date, cents, category, note, linked_id) "
            "VALUES (?, ?, ?, ?, ?, ?, ?)", (user_id, account, date, cents, category, note, linked_id))
        return Transaction(cur.lastrowid, account, date, cents, category, note, linked_id)

    def link(self, tx_id: int, linked_id: int) -> None:
        self._conn.execute("UPDATE transactions SET linked_id = ? WHERE id = ?", (linked_id, tx_id))

    def transaction_by_id(self, user_id: int, tx_id: int) -> Transaction | None:
        row = self._one(f"SELECT {_TX_COLUMNS} FROM transactions WHERE user_id = ? AND id = ?",
                        user_id, tx_id)
        return Transaction(*row) if row else None

    def delete_transaction(self, user_id: int, tx: Transaction) -> None:
        self._conn.execute("DELETE FROM transactions WHERE user_id = ? AND id IN (?, ?)",
                           (user_id, tx.id, tx.linked_id if tx.linked_id is not None else tx.id))

    def list_transactions(self, user_id: int, account: str, *, date_from: str | None,
                          date_to: str | None, category: str | None,
                          limit: int, offset: int) -> tuple[list[Transaction], int]:
        where = ["user_id = ?", "account = ?"]
        params: list = [user_id, account]
        if date_from is not None:
            where.append("date >= ?")
            params.append(date_from)
        if date_to is not None:
            where.append("date <= ?")
            params.append(date_to)
        if category is not None:
            where.append("category = ?")
            params.append(category)
        condition = " AND ".join(where)
        total = self._one(f"SELECT COUNT(*) FROM transactions WHERE {condition}", *params)[0]
        rows = self._all(f"SELECT {_TX_COLUMNS} FROM transactions WHERE {condition} "
                         "ORDER BY date, id LIMIT ? OFFSET ?", *params, limit, offset)
        return [Transaction(*row) for row in rows], total

    def month_entries(self, user_id: int, month: str) -> list[tuple[str, str, int]]:
        """(category, account currency, cents) of the month's non-transfer transactions."""
        return self._all(
            "SELECT t.category, a.currency, t.cents FROM transactions t "
            "JOIN accounts a ON a.user_id = t.user_id AND a.name = t.account "
            "WHERE t.user_id = ? AND t.date >= ? AND t.date <= ? AND t.category != 'transfer'",
            user_id, f"{month}-01", f"{month}-31")

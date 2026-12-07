import { DatabaseSync, type StatementSync } from "node:sqlite";

export interface User {
  id: number;
  email: string;
  passwordHash: string;
}

export interface Account {
  id: number;
  name: string;
  currency: string;
}

export interface Transaction {
  id: number;
  accountId: number;
  account: string;
  currency: string;
  date: string;
  /** Cents in the account's currency. */
  amount: bigint;
  category: string;
  note: string;
  linkedId: number | null;
}

export interface NewTransaction {
  accountId: number;
  date: string;
  amount: bigint;
  category: string;
  note: string;
}

export interface TransactionFilter {
  from?: string | undefined;
  to?: string | undefined;
  category?: string | undefined;
}

const SCHEMA = `
  CREATE TABLE IF NOT EXISTS users (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    email TEXT NOT NULL UNIQUE,
    password_hash TEXT NOT NULL
  );
  CREATE TABLE IF NOT EXISTS tokens (
    token_hash TEXT PRIMARY KEY,
    user_id INTEGER NOT NULL REFERENCES users(id)
  );
  CREATE TABLE IF NOT EXISTS rates (
    user_id INTEGER NOT NULL REFERENCES users(id),
    currency TEXT NOT NULL,
    rate_micros TEXT NOT NULL,
    PRIMARY KEY (user_id, currency)
  );
  CREATE TABLE IF NOT EXISTS accounts (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER NOT NULL REFERENCES users(id),
    name TEXT NOT NULL,
    currency TEXT NOT NULL,
    UNIQUE (user_id, name)
  );
  CREATE TABLE IF NOT EXISTS transactions (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER NOT NULL REFERENCES users(id),
    account_id INTEGER NOT NULL REFERENCES accounts(id),
    date TEXT NOT NULL,
    amount_cents TEXT NOT NULL,
    category TEXT NOT NULL,
    note TEXT NOT NULL,
    linked_id INTEGER
  );
  CREATE INDEX IF NOT EXISTS transactions_account ON transactions (account_id, date, id);
  CREATE INDEX IF NOT EXISTS transactions_user_date ON transactions (user_id, date);
`;

const TRANSACTION_COLUMNS = `
  t.id, t.account_id, a.name AS account, a.currency, t.date, t.amount_cents,
  t.category, t.note, t.linked_id
  FROM transactions t JOIN accounts a ON a.id = t.account_id`;

interface TransactionRow {
  id: number;
  account_id: number;
  account: string;
  currency: string;
  date: string;
  amount_cents: string;
  category: string;
  note: string;
  linked_id: number | null;
}

function toTransaction(row: TransactionRow): Transaction {
  return {
    id: row.id,
    accountId: row.account_id,
    account: row.account,
    currency: row.currency,
    date: row.date,
    amount: BigInt(row.amount_cents),
    category: row.category,
    note: row.note,
    linkedId: row.linked_id,
  };
}

/**
 * Persistent storage backed by SQLite. Amounts and rates are stored as decimal
 * integer strings so that they are never limited by 64-bit or floating point range.
 */
export class Store {
  readonly #db: DatabaseSync;
  readonly #statements = new Map<string, StatementSync>();

  constructor(path: string) {
    this.#db = new DatabaseSync(path);
    this.#db.exec("PRAGMA journal_mode = WAL; PRAGMA foreign_keys = ON;");
    this.#db.exec(SCHEMA);
  }

  close(): void {
    this.#db.close();
  }

  #sql(sql: string): StatementSync {
    let statement = this.#statements.get(sql);
    if (!statement) {
      statement = this.#db.prepare(sql);
      this.#statements.set(sql, statement);
    }
    return statement;
  }

  #get<T>(sql: string, ...params: (string | number | null)[]): T | undefined {
    return this.#sql(sql).get(...params) as T | undefined;
  }

  #all<T>(sql: string, ...params: (string | number | null)[]): T[] {
    return this.#sql(sql).all(...params) as T[];
  }

  #run(sql: string, ...params: (string | number | null)[]): number {
    return Number(this.#sql(sql).run(...params).lastInsertRowid);
  }

  /** Runs `work` atomically. */
  transaction<T>(work: () => T): T {
    this.#db.exec("BEGIN IMMEDIATE");
    try {
      const result = work();
      this.#db.exec("COMMIT");
      return result;
    } catch (error) {
      this.#db.exec("ROLLBACK");
      throw error;
    }
  }

  // --- Users and tokens -------------------------------------------------------

  createUser(email: string, passwordHash: string): User {
    const id = this.#run("INSERT INTO users (email, password_hash) VALUES (?, ?)", email, passwordHash);
    return { id, email, passwordHash };
  }

  findUserByEmail(email: string): User | undefined {
    const row = this.#get<{ id: number; email: string; password_hash: string }>(
      "SELECT id, email, password_hash FROM users WHERE email = ?",
      email,
    );
    return row && { id: row.id, email: row.email, passwordHash: row.password_hash };
  }

  findUserByTokenHash(tokenHash: string): User | undefined {
    const row = this.#get<{ id: number; email: string; password_hash: string }>(
      "SELECT u.id, u.email, u.password_hash FROM tokens t JOIN users u ON u.id = t.user_id WHERE t.token_hash = ?",
      tokenHash,
    );
    return row && { id: row.id, email: row.email, passwordHash: row.password_hash };
  }

  createToken(userId: number, tokenHash: string): void {
    this.#run("INSERT INTO tokens (token_hash, user_id) VALUES (?, ?)", tokenHash, userId);
  }

  deleteToken(tokenHash: string): void {
    this.#run("DELETE FROM tokens WHERE token_hash = ?", tokenHash);
  }

  // --- Rates ------------------------------------------------------------------

  setRate(userId: number, currency: string, micros: bigint): void {
    this.#run(
      `INSERT INTO rates (user_id, currency, rate_micros) VALUES (?, ?, ?)
       ON CONFLICT (user_id, currency) DO UPDATE SET rate_micros = excluded.rate_micros`,
      userId,
      currency,
      micros.toString(),
    );
  }

  /** All rates of a user, keyed by currency, in currency order. */
  rates(userId: number): Map<string, bigint> {
    const rows = this.#all<{ currency: string; rate_micros: string }>(
      "SELECT currency, rate_micros FROM rates WHERE user_id = ? ORDER BY currency",
      userId,
    );
    return new Map(rows.map((row) => [row.currency, BigInt(row.rate_micros)]));
  }

  // --- Accounts ---------------------------------------------------------------

  createAccount(userId: number, name: string, currency: string): Account {
    const id = this.#run("INSERT INTO accounts (user_id, name, currency) VALUES (?, ?, ?)", userId, name, currency);
    return { id, name, currency };
  }

  findAccount(userId: number, name: string): Account | undefined {
    return this.#get<Account>("SELECT id, name, currency FROM accounts WHERE user_id = ? AND name = ?", userId, name);
  }

  accounts(userId: number): Account[] {
    return this.#all<Account>("SELECT id, name, currency FROM accounts WHERE user_id = ? ORDER BY name", userId);
  }

  /** Balances in cents of all of a user's accounts that have transactions, keyed by account id. */
  balances(userId: number): Map<number, bigint> {
    const balances = new Map<number, bigint>();
    const rows = this.#all<{ account_id: number; amount_cents: string }>(
      "SELECT account_id, amount_cents FROM transactions WHERE user_id = ?",
      userId,
    );
    for (const row of rows) {
      balances.set(row.account_id, (balances.get(row.account_id) ?? 0n) + BigInt(row.amount_cents));
    }
    return balances;
  }

  balance(accountId: number): bigint {
    const rows = this.#all<{ amount_cents: string }>(
      "SELECT amount_cents FROM transactions WHERE account_id = ?",
      accountId,
    );
    return rows.reduce((sum, row) => sum + BigInt(row.amount_cents), 0n);
  }

  // --- Transactions -------------------------------------------------------------

  insertTransaction(userId: number, tx: NewTransaction, linkedId: number | null = null): number {
    return this.#run(
      `INSERT INTO transactions (user_id, account_id, date, amount_cents, category, note, linked_id)
       VALUES (?, ?, ?, ?, ?, ?, ?)`,
      userId,
      tx.accountId,
      tx.date,
      tx.amount.toString(),
      tx.category,
      tx.note,
      linkedId,
    );
  }

  /** Creates two transactions linked to each other; the first gets the lower id. */
  insertTransfer(userId: number, out: NewTransaction, into: NewTransaction): [number, number] {
    return this.transaction(() => {
      const outId = this.insertTransaction(userId, out);
      const intoId = this.insertTransaction(userId, into, outId);
      this.#run("UPDATE transactions SET linked_id = ? WHERE id = ?", intoId, outId);
      return [outId, intoId];
    });
  }

  findTransaction(userId: number, id: number): Transaction | undefined {
    const row = this.#get<TransactionRow>(`SELECT ${TRANSACTION_COLUMNS} WHERE t.user_id = ? AND t.id = ?`, userId, id);
    return row && toTransaction(row);
  }

  /** Deletes a transaction together with its linked leg, if any. */
  deleteTransaction(tx: Transaction): void {
    this.transaction(() => {
      this.#run("DELETE FROM transactions WHERE id = ?", tx.id);
      if (tx.linkedId !== null) this.#run("DELETE FROM transactions WHERE id = ?", tx.linkedId);
    });
  }

  listTransactions(
    accountId: number,
    filter: TransactionFilter,
    limit: number,
    offset: number,
  ): { items: Transaction[]; total: number } {
    const conditions = ["t.account_id = ?"];
    const params: (string | number)[] = [accountId];
    if (filter.from !== undefined) {
      conditions.push("t.date >= ?");
      params.push(filter.from);
    }
    if (filter.to !== undefined) {
      conditions.push("t.date <= ?");
      params.push(filter.to);
    }
    if (filter.category !== undefined) {
      conditions.push("t.category = ?");
      params.push(filter.category);
    }
    const where = conditions.join(" AND ");
    const total = this.#get<{ n: number }>(`SELECT COUNT(*) AS n FROM transactions t WHERE ${where}`, ...params)!.n;
    const rows = this.#all<TransactionRow>(
      `SELECT ${TRANSACTION_COLUMNS} WHERE ${where} ORDER BY t.date, t.id LIMIT ? OFFSET ?`,
      ...params,
      limit,
      offset,
    );
    return { items: rows.map(toTransaction), total };
  }

  /** A user's transactions dated within the given `YYYY-MM` month. */
  transactionsInMonth(userId: number, month: string): Transaction[] {
    const rows = this.#all<TransactionRow>(
      `SELECT ${TRANSACTION_COLUMNS} WHERE t.user_id = ? AND t.date >= ? AND t.date <= ? ORDER BY t.id`,
      userId,
      `${month}-01`,
      `${month}-31`,
    );
    return rows.map(toTransaction);
  }
}

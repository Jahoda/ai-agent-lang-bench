# ledger — personal finance CLI

Build a command-line program `ledger` that tracks money across accounts in several currencies.

## Invocation

```
ledger --db <path> <command> [arguments...]
```

- `--db <path>` is always the first two arguments. The file stores all state between invocations;
  its format is up to you. If it does not exist, the state is empty. Commands that change state
  create or overwrite it.
- Commands that fail must not change the stored state.
- Success: output on stdout, exit code 0.
- Error: exactly one line `error: <message>` on stderr (except `tx import`, see below), nothing on
  stdout, exit code 1.
- Usage error (missing `--db`, unknown command, wrong number of positional arguments, unknown
  option, option without value): `error: usage` on stderr, exit code 2. Usage errors are detected
  before any other validation.

## Values

| Kind | Format |
|---|---|
| account name, category | `^[a-z][a-z0-9_-]{0,31}$` |
| currency | `^[A-Z]{3}$` |
| date | `YYYY-MM-DD`, must be a real calendar date (leap years apply) |
| month | `YYYY-MM`, month 01–12 |
| amount | `^-?[0-9]+(\.[0-9]{1,2})?$` |
| rate | `^[0-9]+(\.[0-9]{1,6})?$`, must be greater than zero |

- Amounts are exact: store them as integer cents. Never use floating point for money.
- Amounts are printed with exactly two decimals and a leading `-` for negative values, no
  thousands separators, e.g. `-1234.50`, `0.00`.
- Rates are printed with exactly six decimals, e.g. `25.310000`.

## Currencies and conversion

- The base currency is `CZK`. A rate means "CZK per 1 unit of the currency". `CZK` has rate 1
  implicitly and its rate cannot be set.
- Converting an amount from currency X to CZK: `cents × rate`, rounded to whole cents.
- Converting CZK to currency Y: `cents ÷ rate(Y)`, rounded to whole cents.
- Converting X to Y (both not CZK, X ≠ Y): first to CZK (rounded), then to Y (rounded).
  Converting a currency to itself does nothing.
- Rounding is always half away from zero (`0.5 → 1`, `-0.5 → -1`).
- Converting from or to a currency without a set rate fails with `no rate for <CUR>`.

## Commands

The order of checks inside a command is the order in which the messages are listed. The first
failing check wins.

### `rate set <CUR> <rate>`
Sets or replaces a rate. Prints `ok`.
Errors: `invalid currency: <CUR>`, `cannot set rate for base currency`, `invalid rate: <rate>`.

### `rate list`
One line per currency with a set rate, sorted by currency: `<CUR> <rate>`. Nothing if none.

### `account add <name> <CUR>`
Creates an account. Prints `ok`.
Errors: `invalid account name: <name>`, `invalid currency: <CUR>`,
`account already exists: <name>`, `no rate for <CUR>` (accounts in non-CZK currencies require a
set rate at creation time).

### `tx add <account> <date> <amount> <category> [note words...]`
Adds a transaction in the account's currency. The note is the remaining arguments joined with
single spaces (may be empty). Prints `tx <id>`.
Transaction ids are positive integers assigned in increasing order starting at 1 and never
reused, not even after deletion. They are shared across all accounts.
Errors: `unknown account: <account>`, `invalid date: <date>`, `invalid amount: <amount>`,
`amount must not be zero`, `invalid category: <category>`.

### `tx delete <id>`
Deletes a transaction. If it is one leg of a transfer, both legs are deleted. Prints `ok`.
Errors: `unknown transaction: <id>` (also when `<id>` is not a positive integer).

### `tx list <account> [--from <date>] [--to <date>] [--category <category>]`
Lists the account's transactions, sorted by date, then id. Filters are inclusive and may appear
in any order. Each line: `<id> <date> <amount> <category> <note>`; when the note is empty, the
line ends after the category (no trailing space).
Errors: `unknown account: <account>`, `invalid date: <date>` (for `--from`, then `--to`),
`invalid category: <category>`.

### `tx import <account> <csv-file>`
Imports transactions from a CSV file.
- First line must be exactly `date,amount,category,note`.
- Fields follow RFC 4180: a field may be quoted with `"`; inside a quoted field `""` is a
  literal `"` and commas are allowed. Fields never contain line breaks. Lines may end with `\n`
  or `\r\n`. Empty lines are ignored.
- Every data row is validated like `tx add` (date, amount, zero amount, category). A row that
  does not have exactly 4 fields is reported as `expected 4 fields`.
- If any row is invalid, nothing is imported. Each problem is printed on stderr as
  `error: line <n>: <message>` (n = line number in the file, header is line 1; at most one
  message per row, rows in file order), exit code 1.
- Otherwise the rows are added in file order (ids assigned in that order) and `imported <count>`
  is printed.
Errors before reading rows: `unknown account: <account>`, `cannot read file: <csv-file>`,
`invalid header`.

### `transfer <from> <to> <date> <amount>`
Moves money between accounts. `<amount>` is in the currency of `<from>` and must be positive.
Creates two linked transactions with category `transfer`: in `<from>` the amount `-<amount>`
with note `to <to>`, in `<to>` the converted amount with note `from <from>`. The `<from>` leg
gets the lower id. Prints `tx <id1> <id2>`.
Errors: `unknown account: <from>`, `unknown account: <to>`,
`cannot transfer to the same account`, `invalid date: <date>`, `invalid amount: <amount>`,
`amount must be positive`, `no rate for <CUR>`.

### `balance [--in <CUR>]`
One line per account sorted by name: `<name> <CUR> <balance>`. Then a line
`total <CUR> <amount>`, where the currency is `--in` (default `CZK`) and the amount is the sum of
every account balance converted separately (each conversion rounded) into that currency.
Errors: `invalid currency: <CUR>`, `no rate for <CUR>`.

### `report <month>`
Summarises all transactions of the month across all accounts, excluding category `transfer`.
Each transaction is converted to CZK on its own (rounded). One line per category:
`<category> <income> <expense> <net>` where income is the sum of positive amounts, expense the
sum of negative amounts (negative or `0.00`), and net their sum. Sorted by net ascending, then
category. Last line: `total <income> <expense> <net>` over all categories.
Errors: `invalid month: <month>`.

### `budget set <category> <amount>`
Sets or replaces the monthly budget of a category in CZK. Prints `ok`.
Errors: `invalid category: <category>`, `invalid amount: <amount>`, `amount must be positive`.

### `budget check <month>`
One line per budget sorted by category: `<category> <spent> <limit> <remaining> <status>`.
- `spent` = max(0, −net) of that category in the month, computed exactly as in `report`.
- `remaining` = limit − spent (may be negative).
- `status` = `OVER` if spent > limit, otherwise `WARN` if spent × 100 ≥ limit × 80, otherwise
  `OK`.
Errors: `invalid month: <month>`.

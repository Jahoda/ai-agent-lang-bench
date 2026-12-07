# ledger — personal finance JSON API

Build an HTTP server with a JSON API that lets users track money across accounts in several
currencies.

## Running

```
./serve <port> <data-path>
```

- Listen on `127.0.0.1:<port>` until killed.
- `<data-path>` is a path (it does not exist at the first start; its parent directory does) where
  the server keeps all persistent state. It may be a file or a directory, the format is up to you.
  State must survive a restart of the server with the same `<data-path>`.
- `GET /health` returns `200` with `{"status": "ok"}` without authentication. The tests wait for it
  before sending requests.

## Requests and responses

- Request bodies are JSON objects (`Content-Type: application/json`). Every response, except
  `204`, has a JSON body and `Content-Type: application/json`.
- Error responses:

| Status | Body | When |
|---|---|---|
| 400 | `{"error": "bad_request"}` | the body of a request that needs one is not valid JSON or not a JSON object |
| 401 | `{"error": "unauthenticated"}` | missing, malformed or unknown bearer token |
| 404 | `{"error": "not_found"}` | unknown path, or a resource that does not exist or belongs to another user |
| 422 | `{"error": "validation", "fields": {"<field>": "<code>", ...}}` | invalid input, see below |

- Order of checks: route → authentication → resource in the path (404) → body parsing (400) →
  validation (422).
- **Validation.** Every field is checked independently and all failing fields are reported, each
  with the first failing code from its list (in the order given in this document). Fields
  without a problem are not listed. Checks marked *cross-field* run only if every field passed.
  Codes:
  - `required`: field missing, `null` or `""`.
  - `invalid`: wrong JSON type (all inputs are strings) or wrong format, unless the endpoint's
    list of codes says otherwise.
  - other codes are given at each endpoint.
- Query parameters are validated the same way (they are strings; an empty value is treated as
  missing). Unknown body fields and query parameters are ignored.

## Values

| Kind | Format |
|---|---|
| email | `^[^@\s]+@[^@\s]+\.[^@\s]+$`, at most 254 characters; stored and returned lower-cased |
| password | 8 to 72 characters |
| account name, category | `^[a-z][a-z0-9_-]{0,31}$` |
| currency | `^[A-Z]{3}$` |
| date | `YYYY-MM-DD`, must be a real calendar date (leap years apply) |
| month | `YYYY-MM`, month 01–12 |
| amount | string matching `^-?[0-9]+(\.[0-9]{1,2})?$` |
| rate | string matching `^[0-9]+(\.[0-9]{1,6})?$`, must be greater than zero |
| note | string of at most 200 characters, may be empty; missing or `null` means `""` |

- Amounts are exact: store them as integer cents. Never use floating point for money.
- Amounts are returned as strings with exactly two decimals and a leading `-` for negative
  values, no thousands separators, e.g. `"-1234.50"`, `"0.00"`.
- Rates are returned as strings with exactly six decimals, e.g. `"25.310000"`.
- Ids (users, transactions) are JSON integers, assigned in increasing order starting at 1 and
  never reused, not even after deletion. Transaction ids are shared by all users and accounts.

## Currencies and conversion

- The base currency is `CZK`. A rate means "CZK per 1 unit of the currency". `CZK` has rate 1
  implicitly and its rate cannot be set. Rates belong to the user who set them and cannot be
  deleted.
- Converting an amount from currency X to CZK: `cents × rate`, rounded to whole cents.
- Converting CZK to currency Y: `cents ÷ rate(Y)`, rounded to whole cents.
- Converting X to Y (both not CZK, X ≠ Y): first to CZK (rounded), then to Y (rounded).
  Converting a currency to itself does nothing.
- Rounding is always half away from zero (`0.5 → 1`, `-0.5 → -1`).

## Users and authentication

All endpoints except `GET /health`, `POST /users` and `POST /tokens` require the header
`Authorization: Bearer <token>`. All data (rates, accounts, transactions) belongs to the
authenticated user; other users' data behaves as if it did not exist.

### `POST /users`
Body `{"email", "password"}`. Registers a user. `201` with `{"id": <id>, "email": "<email>"}`.
Codes: `email`: `required`, `invalid`, `taken` (case-insensitive); `password`: `required`,
`invalid`.

### `POST /tokens`
Body `{"email", "password"}`. Logs in. `201` with `{"token": "<token>"}`, an opaque string of
at least 32 characters. A user may have many tokens.
Codes: `email`: `required`; `password`: `required`. If both are present but do not match a user's
credentials (email compared case-insensitively; values that are not strings never match): `401`
with `{"error": "invalid_credentials"}`.

### `DELETE /tokens/current`
Revokes the token used for this request. `204`.

### `GET /me`
`200` with `{"id": <id>, "email": "<email>"}`.

## Rates

### `PUT /rates/{currency}`
Body `{"rate"}`. Sets or replaces a rate. `200` with `{"currency": "<CUR>", "rate": "<rate>"}`.
Codes: `currency` (from the path): `invalid`, `base_currency`; `rate`: `required`, `invalid`.

### `GET /rates`
`200` with `{"data": [{"currency", "rate"}, ...]}`, sorted by currency.

## Accounts

An account object: `{"name", "currency", "balance"}`, balance in the account's currency.

### `POST /accounts`
Body `{"name", "currency"}`. `201` with the account.
Codes: `name`: `required`, `invalid`, `taken`; `currency`: `required`, `invalid`, `no_rate`
(accounts in non-CZK currencies require a set rate).

### `GET /accounts?currency=<CUR>`
`200` with `{"data": [<account>, ...], "total": {"currency": "<CUR>", "amount": "<amount>"}}`.
Accounts sorted by name. The total is the sum of every balance converted separately (each
conversion rounded) into `currency` (default `CZK`).
Codes: `currency`: `invalid`, `no_rate`.

### `GET /accounts/{name}`
`200` with the account.

## Transactions

A transaction object:
`{"id", "account", "date", "amount", "category", "note", "linked_id"}` where `linked_id` is the
id of the other leg of a transfer, otherwise `null`.

### `POST /accounts/{name}/transactions`
Body `{"date", "amount", "category", "note"}`. Adds a transaction in the account's currency.
`201` with the transaction.
Codes: `date`: `required`, `invalid`; `amount`: `required`, `invalid`, `zero` (amount is zero);
`category`: `required`, `invalid`; `note`: `invalid`.

### `GET /accounts/{name}/transactions?from=&to=&category=&page=&per_page=`
Lists the account's transactions sorted by date, then id. `from`/`to` are inclusive dates,
`category` an exact category. Pagination: `page` ≥ 1 (default 1), `per_page` 1–100 (default 20),
both decimal integers without sign or leading zeros. `200` with
`{"data": [<transaction>, ...], "page": <n>, "per_page": <n>, "total": <matching count>}`;
a page past the end has empty `data`.
Codes: `from`, `to`: `invalid`; `category`: `invalid`; `page`, `per_page`: `invalid`.

### `GET /transactions/{id}`
`200` with the transaction. A non-numeric id is `404`.

### `DELETE /transactions/{id}`
Deletes a transaction; if it is one leg of a transfer, both legs are deleted. `204`.

## Transfers

### `POST /transfers`
Body `{"from", "to", "date", "amount"}`. `amount` is in the currency of `from` and must be
positive. Creates two linked transactions with category `transfer`: in `from` the amount
`-<amount>` with note `to <to>`, in `to` the converted amount with note `from <from>`. The
`from` leg gets the lower id. `201` with `{"from": <transaction>, "to": <transaction>}`.
Codes: `from`: `required`, `unknown_account` (any value that is not the name of one of the user's
accounts, including non-strings); `to`: the same as `from`;
`date`: `required`, `invalid`; `amount`: `required`, `invalid`, `not_positive`;
cross-field: `to`: `same_account`.

## Reports

### `GET /reports/{month}`
Summarises the user's transactions of the month across all accounts, excluding category
`transfer`. Each transaction is converted to CZK on its own (rounded). `200` with
```
{"month": "2026-01", "currency": "CZK",
 "categories": [{"category", "income", "expense", "net"}, ...],
 "total": {"income", "expense", "net"}}
```
`income` is the sum of positive amounts, `expense` the sum of negative amounts (negative or
`"0.00"`), `net` their sum. Categories sorted by net ascending, then category.
Codes: `month` (from the path): `invalid`.

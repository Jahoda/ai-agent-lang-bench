# ledger — extension: budgets and CSV import

This extends the API described in SPEC.md. Everything in SPEC.md still applies (errors, order of
checks, validation rules, values, authentication, per-user data) and its behaviour must not
change. All new endpoints require authentication.

## Budgets

A budget is a monthly limit in CZK for one category. Budgets belong to the user.

### `PUT /budgets/{category}`
Body `{"limit"}`. Sets or replaces the budget. `200` with
`{"category": "<category>", "limit": "<amount>"}`.
Codes: `category` (from the path): `invalid`; `limit`: `required`, `invalid`, `not_positive`.

### `DELETE /budgets/{category}`
Deletes the budget. `204`; `404` if the user has no budget for that category.

### `GET /budgets/{month}/status`
`200` with `{"month": "<month>", "data": [<status>, ...]}`, one entry per budget of the user
sorted by category:
`{"category", "spent", "limit", "remaining", "status"}`.
- `spent` = max(0, −net) of that category in the month, where net is computed exactly as in
  `GET /reports/{month}` (converted to CZK per transaction, category `transfer` never counts).
- `remaining` = limit − spent (may be negative).
- `status` = `"over"` if spent > limit, otherwise `"warn"` if spent × 100 ≥ limit × 80,
  otherwise `"ok"`.
Codes: `month` (from the path): `invalid`.

## CSV import

### `POST /accounts/{name}/imports`
The request body is CSV text (`Content-Type: text/csv`, parameters such as `charset` allowed).
Adds transactions to the account. Order of checks: route → authentication → account (`404`) →
content type (anything else: `415` with `{"error": "unsupported_media_type"}`) → body not valid
UTF-8 (`400` `{"error": "bad_request"}`) → header → rows.

- The first line must be exactly `date,amount,category,note`, otherwise `422` with
  `{"error": "invalid_header"}` (also for an empty body).
- Fields follow RFC 4180: a field may be quoted with `"`; inside a quoted field `""` is a literal
  `"` and commas are allowed. Fields never contain line breaks. Lines end with `\n` or `\r\n`;
  the last line may lack the line ending. Empty lines are ignored.
- Each data row must have exactly 4 fields (a malformed quoted field counts as a wrong number of
  fields) and is validated like `POST /accounts/{name}/transactions`, checking `date`, `amount`,
  `category` and `note` in this order and stopping at the first problem of the row. The note may
  be empty.
- If any row is invalid, nothing is imported: `422` with
  `{"error": "import", "rows": [{"line": <n>, "field": "<field>", "code": "<code>"}, ...]}`, one
  entry per invalid row in file order, `n` = line number in the body (header is line 1). For a
  wrong number of fields: `"field": null, "code": "field_count"`.
- Otherwise the rows are added in file order (ids assigned in that order): `201` with
  `{"imported": <count>, "ids": [<id>, ...]}`. A body with only the header imports nothing.

# Reported bugs

Our users and the security team reported these problems with the ledger API (SPEC.md describes
the intended behaviour). Please fix all of them.

1. **Wrong rounding of negative amounts.** A user with an EUR account (rate 0.5) recorded two
   expenses, -0.01 EUR and -0.03 EUR. The monthly report shows expenses of 0.00 and -0.01 CZK
   instead of -0.01 and -0.02. Positive amounts look fine.
2. **Users can see other people's transactions.** Our security team found that a logged-in user
   can read and even delete another user's transaction by guessing its id
   (`GET /transactions/{id}`, `DELETE /transactions/{id}`).
3. **Pagination skips the newest page.** On `GET /accounts/{name}/transactions` the first page
   shows what should be on the second page, and the first few transactions are never listed.
4. **Monthly report counts transfers.** Moving money between my own accounts shows up in the
   monthly report as a `transfer` category with income and expense.
5. **Deleting a transfer leaves half of it behind.** After deleting one side of a transfer, the
   other account still shows its half.

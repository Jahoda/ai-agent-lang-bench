import { requireAuth } from "../auth.js";
import { ApiError } from "../http.js";
import { BASE_CURRENCY, convert, formatAmount } from "../money.js";
import type { Router } from "../router.js";
import type { Account, Store } from "../store.js";
import * as v from "../validation.js";

const accountView = (account: Account, balance: bigint) => ({
  name: account.name,
  currency: account.currency,
  balance: formatAmount(balance),
});

/** Checks that a currency is the base currency or has a rate set by the user. */
export function knownCurrency(rates: Map<string, bigint>) {
  return (currency: string): v.Check<string> =>
    currency === BASE_CURRENCY || rates.has(currency) ? v.pass(currency) : v.fail("no_rate");
}

/** Resolves a rate that is known to exist (accounts can only be created in rated currencies). */
export function rateLookup(rates: Map<string, bigint>) {
  return (currency: string): bigint => {
    const rate = rates.get(currency);
    if (rate === undefined) throw new Error(`missing rate for ${currency}`);
    return rate;
  };
}

export function registerAccountRoutes(router: Router, store: Store): void {
  router.add(
    "POST",
    "/accounts",
    requireAuth(store, async (ctx) => {
      const body = await ctx.json();
      const rates = store.rates(ctx.user.id);
      const check = new v.Validator();
      const name = check.field(
        "name",
        v.then(v.then(v.requiredString(body.name), v.name), (n) =>
          store.findAccount(ctx.user.id, n) ? v.fail("taken") : v.pass(n),
        ),
      );
      const currency = check.field(
        "currency",
        v.then(v.then(v.requiredString(body.currency), v.currency), knownCurrency(rates)),
      );
      check.finish();

      const account = store.createAccount(ctx.user.id, name!, currency!);
      return { status: 201, body: accountView(account, 0n) };
    }),
  );

  router.add(
    "GET",
    "/accounts",
    requireAuth(store, (ctx) => {
      const rates = store.rates(ctx.user.id);
      const check = new v.Validator();
      const target = check.field(
        "currency",
        v.then(v.optionalString(ctx.query.get("currency")), (c) =>
          c === undefined ? v.pass(BASE_CURRENCY) : v.then(v.currency(c), knownCurrency(rates)),
        ),
      );
      check.finish();

      const balances = store.balances(ctx.user.id);
      const rateOf = rateLookup(rates);
      let total = 0n;
      const data = store.accounts(ctx.user.id).map((account) => {
        const balance = balances.get(account.id) ?? 0n;
        total += convert(balance, account.currency, target!, rateOf);
        return accountView(account, balance);
      });
      return { status: 200, body: { data, total: { currency: target, amount: formatAmount(total) } } };
    }),
  );

  router.add(
    "GET",
    "/accounts/{name}",
    requireAuth(store, (ctx) => {
      const account = store.findAccount(ctx.user.id, ctx.params.name!);
      if (!account) throw ApiError.notFound();
      return { status: 200, body: accountView(account, store.balance(account.id)) };
    }),
  );
}

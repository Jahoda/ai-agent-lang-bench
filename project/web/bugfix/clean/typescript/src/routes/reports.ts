import { requireAuth } from "../auth.js";
import { BASE_CURRENCY, convert, formatAmount } from "../money.js";
import type { Router } from "../router.js";
import type { Store } from "../store.js";
import * as v from "../validation.js";
import { rateLookup } from "./accounts.js";
import { TRANSFER_CATEGORY } from "./transactions.js";

interface Totals {
  income: bigint;
  expense: bigint;
}

const net = (t: Totals) => t.income + t.expense;

const totalsView = (t: Totals) => ({
  income: formatAmount(t.income),
  expense: formatAmount(t.expense),
  net: formatAmount(net(t)),
});

function add(totals: Totals, cents: bigint): void {
  if (cents > 0n) totals.income += cents;
  else totals.expense += cents;
}

export function registerReportRoutes(router: Router, store: Store): void {
  router.add(
    "GET",
    "/reports/{month}",
    requireAuth(store, (ctx) => {
      const check = new v.Validator();
      const month = check.field("month", v.month(ctx.params.month!));
      check.finish();

      const rateOf = rateLookup(store.rates(ctx.user.id));
      const byCategory = new Map<string, Totals>();
      const total: Totals = { income: 0n, expense: 0n };
      for (const tx of store.transactionsInMonth(ctx.user.id, month!)) {
        if (tx.category === TRANSFER_CATEGORY) continue;
        const czk = convert(tx.amount, tx.currency, BASE_CURRENCY, rateOf);
        let totals = byCategory.get(tx.category);
        if (!totals) byCategory.set(tx.category, (totals = { income: 0n, expense: 0n }));
        add(totals, czk);
        add(total, czk);
      }

      const categories = [...byCategory]
        .sort(([nameA, a], [nameB, b]) => {
          const diff = net(a) - net(b);
          if (diff !== 0n) return diff < 0n ? -1 : 1;
          return nameA < nameB ? -1 : nameA > nameB ? 1 : 0;
        })
        .map(([category, totals]) => ({ category, ...totalsView(totals) }));

      return {
        status: 200,
        body: { month, currency: BASE_CURRENCY, categories, total: totalsView(total) },
      };
    }),
  );
}

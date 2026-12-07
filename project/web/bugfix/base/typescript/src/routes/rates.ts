import { requireAuth } from "../auth.js";
import { BASE_CURRENCY, formatRate } from "../money.js";
import type { Router } from "../router.js";
import type { Store } from "../store.js";
import * as v from "../validation.js";

const rateView = (currency: string, micros: bigint) => ({ currency, rate: formatRate(micros) });

export function registerRateRoutes(router: Router, store: Store): void {
  router.add(
    "PUT",
    "/rates/{currency}",
    requireAuth(store, async (ctx) => {
      const body = await ctx.json();
      const check = new v.Validator();
      const currency = check.field(
        "currency",
        v.then(v.currency(ctx.params.currency!), (c) => (c === BASE_CURRENCY ? v.fail("base_currency") : v.pass(c))),
      );
      const rate = check.field("rate", v.then(v.requiredString(body.rate), v.rate));
      check.finish();

      store.setRate(ctx.user.id, currency!, rate!);
      return { status: 200, body: rateView(currency!, rate!) };
    }),
  );

  router.add(
    "GET",
    "/rates",
    requireAuth(store, (ctx) => {
      const data = [...store.rates(ctx.user.id)].map(([currency, micros]) => rateView(currency, micros));
      return { status: 200, body: { data } };
    }),
  );
}

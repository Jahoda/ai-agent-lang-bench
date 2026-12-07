import { requireAuth } from "../auth.js";
import { ApiError } from "../http.js";
import { convert, formatAmount } from "../money.js";
import type { Router } from "../router.js";
import type { Account, Store, Transaction } from "../store.js";
import * as v from "../validation.js";
import { rateLookup } from "./accounts.js";

export const TRANSFER_CATEGORY = "transfer";
const NOTE_MAX_LENGTH = 200;
const DEFAULT_PER_PAGE = 20;
const MAX_PER_PAGE = 100;
const ID_RE = /^[0-9]+$/;

export const transactionView = (tx: Transaction) => ({
  id: tx.id,
  account: tx.account,
  date: tx.date,
  amount: formatAmount(tx.amount),
  category: tx.category,
  note: tx.note,
  linked_id: tx.linkedId,
});

const nonZero = (cents: bigint): v.Check<bigint> => (cents === 0n ? v.fail("zero") : v.pass(cents));
const positive = (cents: bigint): v.Check<bigint> => (cents > 0n ? v.pass(cents) : v.fail("not_positive"));

function note(value: unknown): v.Check<string> {
  if (value === undefined || value === null) return v.pass("");
  if (typeof value !== "string" || [...value].length > NOTE_MAX_LENGTH) return v.fail("invalid");
  return v.pass(value);
}

function parseId(text: string): number | undefined {
  if (!ID_RE.test(text)) return undefined;
  const id = Number(text);
  return Number.isSafeInteger(id) ? id : undefined;
}

export function registerTransactionRoutes(router: Router, store: Store): void {
  const findAccount = (userId: number, name: string): Account => {
    const account = store.findAccount(userId, name);
    if (!account) throw ApiError.notFound();
    return account;
  };

  const findTransaction = (userId: number, idText: string): Transaction => {
    const id = parseId(idText);
    const tx = id === undefined ? undefined : store.findTransaction(userId, id);
    if (!tx) throw ApiError.notFound();
    return tx;
  };

  router.add(
    "POST",
    "/accounts/{name}/transactions",
    requireAuth(store, async (ctx) => {
      const account = findAccount(ctx.user.id, ctx.params.name!);
      const body = await ctx.json();
      const check = new v.Validator();
      const date = check.field("date", v.then(v.requiredString(body.date), v.date));
      const amount = check.field("amount", v.then(v.then(v.requiredString(body.amount), v.amount), nonZero));
      const category = check.field("category", v.then(v.requiredString(body.category), v.name));
      const noteText = check.field("note", note(body.note));
      check.finish();

      const id = store.insertTransaction(ctx.user.id, {
        accountId: account.id,
        date: date!,
        amount: amount!,
        category: category!,
        note: noteText!,
      });
      return { status: 201, body: transactionView(store.findTransaction(ctx.user.id, id)!) };
    }),
  );

  router.add(
    "GET",
    "/accounts/{name}/transactions",
    requireAuth(store, (ctx) => {
      const account = findAccount(ctx.user.id, ctx.params.name!);
      const query = (key: string) => v.optionalString(ctx.query.get(key));
      const optional =
        <T>(next: (text: string) => v.Check<T>) =>
        (text: string | undefined): v.Check<T | undefined> =>
          text === undefined ? v.pass(undefined) : next(text);

      const check = new v.Validator();
      const from = check.field("from", v.then(query("from"), optional(v.date)));
      const to = check.field("to", v.then(query("to"), optional(v.date)));
      const category = check.field("category", v.then(query("category"), optional(v.name)));
      const page = check.field("page", v.then(query("page"), optional(v.positiveInteger())));
      const perPage = check.field("per_page", v.then(query("per_page"), optional(v.positiveInteger(MAX_PER_PAGE))));
      check.finish();

      const pageNumber = page ?? 1;
      const limit = perPage ?? DEFAULT_PER_PAGE;
      const offset = Math.min((pageNumber - 1) * limit, Number.MAX_SAFE_INTEGER);
      const { items, total } = store.listTransactions(account.id, { from, to, category }, limit, offset);
      return {
        status: 200,
        body: { data: items.map(transactionView), page: pageNumber, per_page: limit, total },
      };
    }),
  );

  router.add(
    "GET",
    "/transactions/{id}",
    requireAuth(store, (ctx) => ({
      status: 200,
      body: transactionView(findTransaction(ctx.user.id, ctx.params.id!)),
    })),
  );

  router.add(
    "DELETE",
    "/transactions/{id}",
    requireAuth(store, (ctx) => {
      store.deleteTransaction(findTransaction(ctx.user.id, ctx.params.id!));
      return { status: 204 };
    }),
  );

  router.add(
    "POST",
    "/transfers",
    requireAuth(store, async (ctx) => {
      const body = await ctx.json();
      const existingAccount = (value: unknown): v.Check<Account> => {
        if (v.isMissing(value)) return v.fail("required");
        const account = typeof value === "string" ? store.findAccount(ctx.user.id, value) : undefined;
        return account ? v.pass(account) : v.fail("unknown_account");
      };

      const check = new v.Validator();
      const from = check.field("from", existingAccount(body.from));
      const to = check.field("to", existingAccount(body.to));
      const date = check.field("date", v.then(v.requiredString(body.date), v.date));
      const amount = check.field("amount", v.then(v.then(v.requiredString(body.amount), v.amount), positive));
      if (check.valid && from!.id === to!.id) check.fail("to", "same_account");
      check.finish();

      const converted = convert(amount!, from!.currency, to!.currency, rateLookup(store.rates(ctx.user.id)));
      const [outId, intoId] = store.insertTransfer(
        ctx.user.id,
        { accountId: from!.id, date: date!, amount: -amount!, category: TRANSFER_CATEGORY, note: `to ${to!.name}` },
        { accountId: to!.id, date: date!, amount: converted, category: TRANSFER_CATEGORY, note: `from ${from!.name}` },
      );
      return {
        status: 201,
        body: {
          from: transactionView(store.findTransaction(ctx.user.id, outId)!),
          to: transactionView(store.findTransaction(ctx.user.id, intoId)!),
        },
      };
    }),
  );
}

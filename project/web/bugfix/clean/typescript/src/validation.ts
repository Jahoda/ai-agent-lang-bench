import { ApiError } from "./http.js";
import { parseAmount, parseRate } from "./money.js";

/** Outcome of checking one field: the parsed value or the first failing error code. */
export type Check<T> = { ok: true; value: T } | { ok: false; code: string };

export const pass = <T>(value: T): Check<T> => ({ ok: true, value });
export const fail = (code: string): Check<never> => ({ ok: false, code });

/** Continues a successful check with another one. */
export function then<T, U>(check: Check<T>, next: (value: T) => Check<U>): Check<U> {
  return check.ok ? next(check.value) : check;
}

export function isMissing(value: unknown): value is undefined | null | "" {
  return value === undefined || value === null || value === "";
}

/** Collects failing fields of one request and raises a 422 with all of them. */
export class Validator {
  readonly #fields: Record<string, string> = {};

  field<T>(name: string, check: Check<T>): T | undefined {
    if (check.ok) return check.value;
    this.#fields[name] = check.code;
    return undefined;
  }

  fail(name: string, code: string): void {
    this.#fields[name] = code;
  }

  get valid(): boolean {
    return Object.keys(this.#fields).length === 0;
  }

  /** Throws a 422 listing every failed field, if any. */
  finish(): void {
    if (!this.valid) {
      throw new ApiError(422, { error: "validation", fields: this.#fields });
    }
  }
}

// --- Field checks -----------------------------------------------------------

const EMAIL_RE = /^[^@\s]+@[^@\s]+\.[^@\s]+$/;
const NAME_RE = /^[a-z][a-z0-9_-]{0,31}$/;
const CURRENCY_RE = /^[A-Z]{3}$/;
const DATE_RE = /^(\d{4})-(\d{2})-(\d{2})$/;
const MONTH_RE = /^\d{4}-(0[1-9]|1[0-2])$/;
const POSITIVE_INT_RE = /^[1-9][0-9]*$/;

/** A present string value; `required` when missing, `invalid` when not a string. */
export function requiredString(value: unknown): Check<string> {
  if (isMissing(value)) return fail("required");
  return typeof value === "string" ? pass(value) : fail("invalid");
}

/** An optional string value: `undefined` when missing. */
export function optionalString(value: unknown): Check<string | undefined> {
  if (isMissing(value)) return pass(undefined);
  return typeof value === "string" ? pass(value) : fail("invalid");
}

const matching = (re: RegExp) => (text: string): Check<string> => (re.test(text) ? pass(text) : fail("invalid"));

export const email = (text: string): Check<string> =>
  text.length <= 254 && EMAIL_RE.test(text) ? pass(text.toLowerCase()) : fail("invalid");

export function password(text: string): Check<string> {
  const length = [...text].length;
  return length >= 8 && length <= 72 ? pass(text) : fail("invalid");
}

export const name = matching(NAME_RE);
export const currency = matching(CURRENCY_RE);
export const month = matching(MONTH_RE);

export function date(text: string): Check<string> {
  const match = DATE_RE.exec(text);
  if (!match) return fail("invalid");
  const [year, mon, day] = [Number(match[1]), Number(match[2]), Number(match[3])];
  if (mon < 1 || mon > 12 || day < 1) return fail("invalid");
  return day <= daysInMonth(year, mon) ? pass(text) : fail("invalid");
}

const DAYS_IN_MONTH = [31, 28, 31, 30, 31, 30, 31, 31, 30, 31, 30, 31];

function daysInMonth(year: number, month: number): number {
  const leap = (year % 4 === 0 && year % 100 !== 0) || year % 400 === 0;
  return month === 2 && leap ? 29 : DAYS_IN_MONTH[month - 1]!;
}

export function amount(text: string): Check<bigint> {
  const cents = parseAmount(text);
  return cents === null ? fail("invalid") : pass(cents);
}

export function rate(text: string): Check<bigint> {
  const micros = parseRate(text);
  return micros === null ? fail("invalid") : pass(micros);
}

export function positiveInteger(max?: number) {
  return (text: string): Check<number> => {
    if (!POSITIVE_INT_RE.test(text)) return fail("invalid");
    const value = Number(text);
    return max !== undefined && value > max ? fail("invalid") : pass(value);
  };
}

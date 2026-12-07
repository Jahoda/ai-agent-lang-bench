/** Exact money arithmetic: amounts are integer cents, rates are integer millionths. */

export const BASE_CURRENCY = "CZK";

const AMOUNT_RE = /^-?[0-9]+(\.[0-9]{1,2})?$/;
const RATE_RE = /^[0-9]+(\.[0-9]{1,6})?$/;
const RATE_SCALE = 1_000_000n;

function parseFixed(text: string, decimals: number): bigint {
  const negative = text.startsWith("-");
  const unsigned = negative ? text.slice(1) : text;
  const [whole = "0", fraction = ""] = unsigned.split(".");
  const value = BigInt(whole) * 10n ** BigInt(decimals) + BigInt(fraction.padEnd(decimals, "0") || "0");
  return negative ? -value : value;
}

function formatFixed(value: bigint, decimals: number): string {
  const negative = value < 0n;
  const abs = negative ? -value : value;
  const scale = 10n ** BigInt(decimals);
  const fraction = (abs % scale).toString().padStart(decimals, "0");
  return `${negative ? "-" : ""}${abs / scale}.${fraction}`;
}

/** Parses an amount string into cents, or returns null if the format is wrong. */
export function parseAmount(text: string): bigint | null {
  return AMOUNT_RE.test(text) ? parseFixed(text, 2) : null;
}

export function formatAmount(cents: bigint): string {
  return formatFixed(cents, 2);
}

/** Parses a rate string into millionths, or returns null if the format is wrong or not positive. */
export function parseRate(text: string): bigint | null {
  if (!RATE_RE.test(text)) return null;
  const rate = parseFixed(text, 6);
  return rate > 0n ? rate : null;
}

export function formatRate(micros: bigint): string {
  return formatFixed(micros, 6);
}

/** Integer division rounding half away from zero; the divisor must be positive. */
function divRound(numerator: bigint, divisor: bigint): bigint {
  const twice = 2n * numerator + divisor;
  const quotient = twice / (2n * divisor);
  return twice < 0n && twice % (2n * divisor) !== 0n ? quotient - 1n : quotient;
}

/** Looks up the rate (in millionths of CZK per unit) of a non-base currency. */
export type RateLookup = (currency: string) => bigint;

export function convert(cents: bigint, from: string, to: string, rateOf: RateLookup): bigint {
  if (from === to) return cents;
  const czk = from === BASE_CURRENCY ? cents : divRound(cents * rateOf(from), RATE_SCALE);
  return to === BASE_CURRENCY ? czk : divRound(czk * RATE_SCALE, rateOf(to));
}

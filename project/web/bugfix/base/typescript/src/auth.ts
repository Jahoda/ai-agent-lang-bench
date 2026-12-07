import { createHash, randomBytes, scrypt, timingSafeEqual } from "node:crypto";
import { promisify } from "node:util";
import { ApiError } from "./http.js";
import type { Handler, RequestContext } from "./router.js";
import type { Store, User } from "./store.js";

const scryptAsync = promisify(scrypt) as (password: string, salt: Buffer, keylen: number) => Promise<Buffer>;
const KEY_LENGTH = 32;

export async function hashPassword(password: string): Promise<string> {
  const salt = randomBytes(16);
  const key = await scryptAsync(password, salt, KEY_LENGTH);
  return `${salt.toString("hex")}:${key.toString("hex")}`;
}

export async function verifyPassword(password: string, stored: string): Promise<boolean> {
  const [saltHex, keyHex] = stored.split(":");
  if (!saltHex || !keyHex) return false;
  const expected = Buffer.from(keyHex, "hex");
  const actual = await scryptAsync(password, Buffer.from(saltHex, "hex"), expected.length);
  return timingSafeEqual(actual, expected);
}

export function newToken(): string {
  return randomBytes(32).toString("base64url");
}

/** Tokens are stored only as hashes so a leaked database does not leak sessions. */
export function hashToken(token: string): string {
  return createHash("sha256").update(token).digest("hex");
}

export interface AuthedContext extends RequestContext {
  readonly user: User;
  readonly tokenHash: string;
}

const BEARER_RE = /^Bearer ([^\s]+)$/;

/** Wraps a handler so that it only runs for requests with a valid bearer token. */
export function requireAuth(store: Store, handler: Handler<AuthedContext>): Handler<RequestContext> {
  return (ctx) => {
    const match = BEARER_RE.exec(ctx.req.headers.authorization ?? "");
    if (!match) throw ApiError.unauthenticated();
    const tokenHash = hashToken(match[1]!);
    const user = store.findUserByTokenHash(tokenHash);
    if (!user) throw ApiError.unauthenticated();
    return handler({ ...ctx, user, tokenHash });
  };
}

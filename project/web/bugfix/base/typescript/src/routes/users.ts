import { hashPassword, hashToken, newToken, requireAuth, verifyPassword } from "../auth.js";
import { ApiError } from "../http.js";
import type { Router } from "../router.js";
import type { Store, User } from "../store.js";
import * as v from "../validation.js";

const userView = (user: User) => ({ id: user.id, email: user.email });

export function registerUserRoutes(router: Router, store: Store): void {
  router.add("POST", "/users", async (ctx) => {
    const body = await ctx.json();
    const check = new v.Validator();
    const email = check.field("email", v.then(v.requiredString(body.email), v.email));
    const password = check.field("password", v.then(v.requiredString(body.password), v.password));
    // Hash before the uniqueness check so that the check and the insert are not separated by an await.
    const passwordHash = check.valid ? await hashPassword(password!) : "";
    if (email !== undefined && store.findUserByEmail(email)) check.fail("email", "taken");
    check.finish();

    const user = store.createUser(email!, passwordHash);
    return { status: 201, body: userView(user) };
  });

  router.add("POST", "/tokens", async (ctx) => {
    const body = await ctx.json();
    const check = new v.Validator();
    if (v.isMissing(body.email)) check.fail("email", "required");
    if (v.isMissing(body.password)) check.fail("password", "required");
    check.finish();

    const { email, password } = body;
    const user = typeof email === "string" ? store.findUserByEmail(email.toLowerCase()) : undefined;
    if (!user || typeof password !== "string" || !(await verifyPassword(password, user.passwordHash))) {
      throw new ApiError(401, { error: "invalid_credentials" });
    }
    const token = newToken();
    store.createToken(user.id, hashToken(token));
    return { status: 201, body: { token } };
  });

  router.add(
    "DELETE",
    "/tokens/current",
    requireAuth(store, (ctx) => {
      store.deleteToken(ctx.tokenHash);
      return { status: 204 };
    }),
  );

  router.add(
    "GET",
    "/me",
    requireAuth(store, (ctx) => ({ status: 200, body: userView(ctx.user) })),
  );
}

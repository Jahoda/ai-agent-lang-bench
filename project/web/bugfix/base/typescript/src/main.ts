import { createServer } from "node:http";
import { ApiError, send } from "./http.js";
import { Router } from "./router.js";
import { registerAccountRoutes } from "./routes/accounts.js";
import { registerRateRoutes } from "./routes/rates.js";
import { registerReportRoutes } from "./routes/reports.js";
import { registerTransactionRoutes } from "./routes/transactions.js";
import { registerUserRoutes } from "./routes/users.js";
import { Store } from "./store.js";

function main(argv: string[]): void {
  const [portArg, dataPath] = argv;
  const port = Number(portArg);
  if (!dataPath || !Number.isInteger(port) || port < 0 || port > 65535) {
    console.error("usage: serve <port> <data-path>");
    process.exit(2);
  }

  const store = new Store(dataPath);
  const router = new Router().add("GET", "/health", () => ({ status: 200, body: { status: "ok" } }));
  registerUserRoutes(router, store);
  registerRateRoutes(router, store);
  registerAccountRoutes(router, store);
  registerTransactionRoutes(router, store);
  registerReportRoutes(router, store);

  const server = createServer((req, res) => {
    router.handle(req).then(
      (response) => send(res, response),
      (error: unknown) => {
        if (error instanceof ApiError) {
          send(res, { status: error.status, body: error.body });
        } else {
          console.error(error);
          send(res, { status: 500, body: { error: "internal" } });
        }
      },
    );
  });

  const shutdown = () => {
    server.close();
    store.close();
    process.exit(0);
  };
  process.on("SIGTERM", shutdown);
  process.on("SIGINT", shutdown);

  server.listen(port, "127.0.0.1");
}

main(process.argv.slice(2));

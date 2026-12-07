import type { IncomingMessage } from "node:http";
import { ApiError, parseJsonObject, readBody, type JsonObject, type Response } from "./http.js";

/** Everything a handler needs to know about the incoming request. */
export interface RequestContext {
  readonly req: IncomingMessage;
  readonly params: Record<string, string>;
  readonly query: URLSearchParams;
  /** Reads and parses the body as a JSON object, or throws a 400. */
  json(): Promise<JsonObject>;
}

export type Handler<C> = (ctx: C) => Response | Promise<Response>;

interface Route {
  method: string;
  pattern: RegExp;
  paramNames: string[];
  handler: Handler<RequestContext>;
}

/** Matches requests by method and path template such as `/accounts/{name}`. */
export class Router {
  readonly #routes: Route[] = [];

  add(method: string, template: string, handler: Handler<RequestContext>): this {
    const paramNames: string[] = [];
    const source = template.replace(/\{(\w+)\}/g, (_, param: string) => {
      paramNames.push(param);
      return "([^/]+)";
    });
    this.#routes.push({ method, pattern: new RegExp(`^${source}$`), paramNames, handler });
    return this;
  }

  async handle(req: IncomingMessage): Promise<Response> {
    const url = new URL(req.url ?? "/", "http://localhost");
    for (const route of this.#routes) {
      if (route.method !== req.method) continue;
      const match = route.pattern.exec(url.pathname);
      if (!match) continue;
      const params: Record<string, string> = {};
      route.paramNames.forEach((param, i) => {
        params[param] = decodePathSegment(match[i + 1]!);
      });
      let body: Promise<JsonObject> | undefined;
      return route.handler({
        req,
        params,
        query: url.searchParams,
        json: () => (body ??= readBody(req).then(parseJsonObject)),
      });
    }
    throw ApiError.notFound();
  }
}

function decodePathSegment(segment: string): string {
  try {
    return decodeURIComponent(segment);
  } catch {
    return segment;
  }
}

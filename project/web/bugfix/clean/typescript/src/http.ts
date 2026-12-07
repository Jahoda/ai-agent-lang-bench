import type { IncomingMessage, ServerResponse } from "node:http";

export type JsonObject = Record<string, unknown>;

export interface Response {
  status: number;
  body?: unknown;
}

/** An error that maps directly to an API error response. */
export class ApiError extends Error {
  constructor(
    readonly status: number,
    readonly body: JsonObject,
  ) {
    super(`HTTP ${status}`);
  }

  static notFound(): ApiError {
    return new ApiError(404, { error: "not_found" });
  }

  static unauthenticated(): ApiError {
    return new ApiError(401, { error: "unauthenticated" });
  }

  static badRequest(): ApiError {
    return new ApiError(400, { error: "bad_request" });
  }
}

const MAX_BODY_BYTES = 1 << 20;

export async function readBody(req: IncomingMessage): Promise<string> {
  const chunks: Buffer[] = [];
  let size = 0;
  for await (const chunk of req) {
    const buffer = chunk as Buffer;
    size += buffer.length;
    if (size > MAX_BODY_BYTES) throw ApiError.badRequest();
    chunks.push(buffer);
  }
  return Buffer.concat(chunks).toString("utf8");
}

/** Parses a request body that must be a JSON object. */
export function parseJsonObject(text: string): JsonObject {
  let value: unknown;
  try {
    value = JSON.parse(text);
  } catch {
    throw ApiError.badRequest();
  }
  if (typeof value !== "object" || value === null || Array.isArray(value)) {
    throw ApiError.badRequest();
  }
  return value as JsonObject;
}

export function send(res: ServerResponse, { status, body }: Response): void {
  if (status === 204 || body === undefined) {
    res.writeHead(status).end();
    return;
  }
  const payload = JSON.stringify(body);
  res
    .writeHead(status, {
      "Content-Type": "application/json",
      "Content-Length": Buffer.byteLength(payload),
    })
    .end(payload);
}

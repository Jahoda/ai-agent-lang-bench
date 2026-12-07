<?php

declare(strict_types=1);

namespace Ledger\Http;

use RuntimeException;

/**
 * An error that maps directly onto an API error response.
 */
final class ApiException extends RuntimeException
{
    /**
     * @param array<string, mixed> $body
     */
    private function __construct(public readonly int $status, public readonly array $body)
    {
        parent::__construct((string) ($body['error'] ?? 'error'), $status);
    }

    public static function badRequest(): self
    {
        return new self(400, ['error' => 'bad_request']);
    }

    public static function unauthenticated(): self
    {
        return new self(401, ['error' => 'unauthenticated']);
    }

    public static function invalidCredentials(): self
    {
        return new self(401, ['error' => 'invalid_credentials']);
    }

    public static function notFound(): self
    {
        return new self(404, ['error' => 'not_found']);
    }

    /**
     * @param array<string, string> $fields
     */
    public static function validation(array $fields): self
    {
        return new self(422, ['error' => 'validation', 'fields' => $fields]);
    }

    public function toResponse(): Response
    {
        return Response::json($this->body, $this->status);
    }
}

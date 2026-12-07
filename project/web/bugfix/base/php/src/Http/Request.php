<?php

declare(strict_types=1);

namespace Ledger\Http;

final class Request
{
    /** @var array<string, mixed>|null */
    private ?array $json = null;

    /**
     * @param array<string, mixed> $query
     */
    public function __construct(
        public readonly string $method,
        public readonly string $path,
        public readonly array $query,
        public readonly ?string $authorization,
        public readonly string $body,
    ) {
    }

    public static function fromGlobals(): self
    {
        $uri = $_SERVER['REQUEST_URI'] ?? '/';
        $path = parse_url($uri, PHP_URL_PATH);
        $rawQuery = parse_url($uri, PHP_URL_QUERY);

        $query = [];
        if (is_string($rawQuery)) {
            parse_str($rawQuery, $query);
        }

        return new self(
            method: strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET'),
            path: is_string($path) ? rawurldecode($path) : '/',
            query: $query,
            authorization: $_SERVER['HTTP_AUTHORIZATION'] ?? null,
            body: (string) file_get_contents('php://input'),
        );
    }

    /**
     * Bearer token from the Authorization header, or null when missing/malformed.
     */
    public function bearerToken(): ?string
    {
        if ($this->authorization === null) {
            return null;
        }
        if (preg_match('/^Bearer ([\x21-\x7E]+)$/', $this->authorization, $m) !== 1) {
            return null;
        }
        return $m[1];
    }

    /**
     * The request body decoded as a JSON object.
     *
     * @return array<string, mixed>
     * @throws ApiException when the body is not a JSON object
     */
    public function json(): array
    {
        if ($this->json !== null) {
            return $this->json;
        }
        try {
            $decoded = json_decode($this->body, false, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw ApiException::badRequest();
        }
        if (!$decoded instanceof \stdClass) {
            throw ApiException::badRequest();
        }
        return $this->json = get_object_vars($decoded);
    }

    /**
     * A query parameter; empty values are treated as missing.
     */
    public function queryParam(string $name): mixed
    {
        $value = $this->query[$name] ?? null;
        return $value === '' ? null : $value;
    }
}

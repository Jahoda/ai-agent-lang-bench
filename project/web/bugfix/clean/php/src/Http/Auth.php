<?php

declare(strict_types=1);

namespace Ledger\Http;

/**
 * The authenticated caller of a request.
 */
final class Auth
{
    public function __construct(
        public readonly int $userId,
        public readonly string $token,
    ) {
    }
}

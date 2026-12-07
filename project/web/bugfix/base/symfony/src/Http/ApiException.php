<?php

namespace App\Http;

use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * An HTTP error whose message is the "error" code of the JSON response.
 */
final class ApiException extends HttpException
{
    public static function badRequest(): self
    {
        return new self(400, 'bad_request');
    }

    public static function unauthenticated(): self
    {
        return new self(401, 'unauthenticated');
    }

    public static function invalidCredentials(): self
    {
        return new self(401, 'invalid_credentials');
    }

    public static function notFound(): self
    {
        return new self(404, 'not_found');
    }
}

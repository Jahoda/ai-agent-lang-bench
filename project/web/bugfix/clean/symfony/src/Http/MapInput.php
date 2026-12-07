<?php

namespace App\Http;

use Symfony\Component\HttpKernel\Attribute\ValueResolver;

/**
 * Maps the JSON body (or the query string) of the request to an input object and validates it.
 *
 * The API reports its own error codes for wrong JSON types, so the input objects keep the raw
 * decoded values and the constraints check their types.
 */
#[\Attribute(\Attribute::TARGET_PARAMETER)]
final class MapInput extends ValueResolver
{
    /**
     * @param bool         $fromQuery       read the query string instead of the JSON body
     * @param list<string> $routeParameters route parameters that are validated with the input
     */
    public function __construct(
        public readonly bool $fromQuery = false,
        public readonly array $routeParameters = [],
    ) {
        parent::__construct(InputValueResolver::class);
    }
}

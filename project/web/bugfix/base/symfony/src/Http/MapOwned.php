<?php

namespace App\Http;

use Symfony\Component\HttpKernel\Attribute\ValueResolver;

/**
 * Loads the account or transaction identified by a route parameter, among those of the
 * authenticated user. A missing or foreign resource is a 404.
 */
#[\Attribute(\Attribute::TARGET_PARAMETER)]
final class MapOwned extends ValueResolver
{
    public function __construct(public readonly string $routeParameter)
    {
        parent::__construct(OwnedResourceValueResolver::class);
    }
}

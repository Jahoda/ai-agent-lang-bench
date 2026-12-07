<?php

namespace App\Security;

use Symfony\Component\HttpKernel\Attribute\ValueResolver;

/**
 * Injects the authenticated user into a controller argument.
 */
#[\Attribute(\Attribute::TARGET_PARAMETER)]
final class CurrentUser extends ValueResolver
{
    public function __construct()
    {
        parent::__construct(CurrentUserValueResolver::class);
    }
}

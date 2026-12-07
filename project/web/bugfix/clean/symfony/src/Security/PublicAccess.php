<?php

namespace App\Security;

/**
 * Marks a controller action that does not require a bearer token.
 */
#[\Attribute(\Attribute::TARGET_CLASS | \Attribute::TARGET_METHOD)]
final class PublicAccess
{
}

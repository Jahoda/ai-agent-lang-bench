<?php

namespace App\Validator;

use Symfony\Component\Validator\Constraint;

/**
 * The currency is the base currency or the authenticated user has set a rate for it.
 */
#[\Attribute(\Attribute::TARGET_PROPERTY)]
final class HasRate extends Constraint
{
    public function __construct(
        public string $message = 'no_rate',
        ?array $groups = null,
        mixed $payload = null,
    ) {
        parent::__construct(null, $groups, $payload);
    }
}

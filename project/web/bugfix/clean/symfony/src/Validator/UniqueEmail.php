<?php

namespace App\Validator;

use Symfony\Component\Validator\Constraint;

/**
 * No user is registered with the email, compared case-insensitively.
 */
#[\Attribute(\Attribute::TARGET_PROPERTY)]
final class UniqueEmail extends Constraint
{
    public function __construct(
        public string $message = 'taken',
        ?array $groups = null,
        mixed $payload = null,
    ) {
        parent::__construct(null, $groups, $payload);
    }
}

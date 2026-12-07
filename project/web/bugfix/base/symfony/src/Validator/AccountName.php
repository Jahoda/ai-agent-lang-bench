<?php

namespace App\Validator;

use Symfony\Component\Validator\Constraint;

/**
 * Checks the value against the account names of the authenticated user: it must be one of
 * them ($mustExist) or none of them.
 */
#[\Attribute(\Attribute::TARGET_PROPERTY)]
final class AccountName extends Constraint
{
    public function __construct(
        public bool $mustExist,
        public string $message,
        ?array $groups = null,
        mixed $payload = null,
    ) {
        parent::__construct(null, $groups, $payload);
    }
}

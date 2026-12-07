<?php

namespace App\Validator;

use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Constraints\Compound;

/**
 * The value must not be missing, null or "". Unlike NotBlank, false and [] are accepted, so
 * that the type check reports them as "invalid".
 */
#[\Attribute(\Attribute::TARGET_PROPERTY)]
final class Required extends Compound
{
    protected function getConstraints(array $options): array
    {
        return [
            new Assert\NotNull(message: 'required'),
            new Assert\NotIdenticalTo('', message: 'required'),
        ];
    }
}

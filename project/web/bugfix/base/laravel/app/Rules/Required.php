<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * A field is missing when it is absent, null or "" (unlike Laravel's `required`,
 * whitespace-only strings and empty arrays are present values here).
 */
class Required implements ValidationRule
{
    public bool $implicit = true;

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($value === null || $value === '') {
            $fail('required');
        }
    }
}

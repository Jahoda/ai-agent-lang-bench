<?php

namespace App\Rules;

use App\Support\CurrencyConverter;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class HasRate implements ValidationRule
{
    public function __construct(private readonly CurrencyConverter $converter) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! $this->converter->supports($value)) {
            $fail('no_rate');
        }
    }
}

<?php

namespace App\Http\Requests;

use App\Support\CurrencyConverter;
use App\Support\Money;
use Closure;

class UpdateRateRequest extends ApiRequest
{
    /**
     * @return array<string, mixed>
     */
    public function validationData(): array
    {
        return [...$this->all(), 'currency' => $this->route('currency')];
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'currency' => ['bail', 'string', 'regex:'.self::CURRENCY,
                function (string $attribute, string $value, Closure $fail) {
                    if ($value === CurrencyConverter::BASE) {
                        $fail('base_currency');
                    }
                },
            ],
            'rate' => ['bail', $this->required(), 'string', 'regex:'.Money::RATE_PATTERN,
                function (string $attribute, string $value, Closure $fail) {
                    if (Money::parseRate($value) <= 0) {
                        $fail('invalid');
                    }
                },
            ],
        ];
    }
}

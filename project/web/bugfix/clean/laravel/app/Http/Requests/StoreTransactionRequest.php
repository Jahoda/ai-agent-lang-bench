<?php

namespace App\Http\Requests;

use App\Support\Money;
use Closure;

class StoreTransactionRequest extends ApiRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'date' => ['bail', $this->required(), ...$this->dateRules()],
            'amount' => ['bail', $this->required(), 'string', 'regex:'.Money::AMOUNT_PATTERN,
                function (string $attribute, string $value, Closure $fail) {
                    if (Money::parseAmount($value) === 0) {
                        $fail('zero');
                    }
                },
            ],
            'category' => ['bail', $this->required(), 'string', 'regex:'.self::CATEGORY],
            'note' => ['bail', 'nullable', 'string', 'max:200'],
        ];
    }

    /**
     * @return array{date: string, amount: int, category: string, note: string}
     */
    public function transactionAttributes(): array
    {
        return [
            'date' => $this->validated('date'),
            'amount' => Money::parseAmount($this->validated('amount')),
            'category' => $this->validated('category'),
            'note' => $this->validated('note') ?? '',
        ];
    }
}

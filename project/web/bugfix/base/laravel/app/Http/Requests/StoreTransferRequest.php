<?php

namespace App\Http\Requests;

use App\Models\Account;
use App\Support\Money;
use Closure;
use Illuminate\Validation\Validator;

class StoreTransferRequest extends ApiRequest
{
    /** @var array<string, Account> */
    private array $accounts = [];

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $knownAccount = function (string $attribute, mixed $value, Closure $fail) {
            $account = is_string($value)
                ? $this->user()->accounts()->where('name', $value)->first()
                : null;

            if ($account === null) {
                $fail('unknown_account');
            } else {
                $this->accounts[$attribute] = $account;
            }
        };

        return [
            'from' => ['bail', $this->required(), $knownAccount],
            'to' => ['bail', $this->required(), $knownAccount],
            'date' => ['bail', $this->required(), ...$this->dateRules()],
            'amount' => ['bail', $this->required(), 'string', 'regex:'.Money::AMOUNT_PATTERN,
                function (string $attribute, string $value, Closure $fail) {
                    if (Money::parseAmount($value) <= 0) {
                        $fail('not_positive');
                    }
                },
            ],
        ];
    }

    /**
     * Cross-field checks, run only when every field is valid on its own.
     *
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                if ($validator->errors()->isEmpty() && $this->input('from') === $this->input('to')) {
                    $validator->errors()->add('to', 'same_account');
                }
            },
        ];
    }

    public function fromAccount(): Account
    {
        return $this->accounts['from'];
    }

    public function toAccount(): Account
    {
        return $this->accounts['to'];
    }

    public function amount(): int
    {
        return Money::parseAmount($this->validated('amount'));
    }
}

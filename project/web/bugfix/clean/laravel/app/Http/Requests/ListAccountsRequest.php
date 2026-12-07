<?php

namespace App\Http\Requests;

use App\Rules\HasRate;
use App\Support\CurrencyConverter;

class ListAccountsRequest extends ApiRequest
{
    protected bool $requiresJsonBody = false;

    public function validationData(): array
    {
        return $this->query();
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'currency' => ['bail', 'nullable', 'string', 'regex:'.self::CURRENCY, new HasRate($this->converter())],
        ];
    }

    public function totalCurrency(): string
    {
        return $this->validated('currency') ?? CurrencyConverter::BASE;
    }

    public function currencyConverter(): CurrencyConverter
    {
        return $this->converter();
    }
}

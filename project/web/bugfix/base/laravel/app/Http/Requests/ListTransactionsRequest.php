<?php

namespace App\Http\Requests;

class ListTransactionsRequest extends ApiRequest
{
    private const POSITIVE_INTEGER = '/^[1-9][0-9]*$/D';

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
            'from' => ['bail', 'nullable', ...$this->dateRules()],
            'to' => ['bail', 'nullable', ...$this->dateRules()],
            'category' => ['bail', 'nullable', 'string', 'regex:'.self::CATEGORY],
            'page' => ['bail', 'nullable', 'string', 'regex:'.self::POSITIVE_INTEGER, 'integer'],
            'per_page' => ['bail', 'nullable', 'string', 'regex:'.self::POSITIVE_INTEGER, 'integer', 'max:100'],
        ];
    }

    public function page(): int
    {
        return (int) ($this->validated('page') ?? 1);
    }

    public function perPage(): int
    {
        return (int) ($this->validated('per_page') ?? 20);
    }
}

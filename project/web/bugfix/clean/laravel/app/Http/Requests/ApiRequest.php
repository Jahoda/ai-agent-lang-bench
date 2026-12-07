<?php

namespace App\Http\Requests;

use App\Rules\Required;
use App\Support\CurrencyConverter;
use Illuminate\Foundation\Http\FormRequest;
use JsonException;
use stdClass;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

/**
 * Base request for the JSON API.
 *
 * Validation messages are the machine-readable error codes from the spec: every
 * built-in format/type rule reports `invalid`, custom rules report their own code.
 */
abstract class ApiRequest extends FormRequest
{
    protected const CATEGORY = '/^[a-z][a-z0-9_-]{0,31}$/D';

    protected const CURRENCY = '/^[A-Z]{3}$/D';

    protected const DATE = '/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/D';

    /**
     * Whether the request must carry a JSON object body.
     */
    protected bool $requiresJsonBody = true;

    private ?CurrencyConverter $converter = null;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        $invalid = ['string', 'regex', 'date_format', 'max', 'between', 'integer'];

        return collect($invalid)->mapWithKeys(fn (string $rule) => ["*.{$rule}" => 'invalid'])->all();
    }

    protected function prepareForValidation(): void
    {
        if ($this->requiresJsonBody && ! $this->hasJsonObjectBody()) {
            throw new BadRequestHttpException('The request body must be a JSON object.');
        }
    }

    private function hasJsonObjectBody(): bool
    {
        try {
            return json_decode($this->getContent(), flags: JSON_THROW_ON_ERROR) instanceof stdClass;
        } catch (JsonException) {
            return false;
        }
    }

    protected function required(): Required
    {
        return new Required;
    }

    /**
     * @return array<int, string>
     */
    protected function dateRules(): array
    {
        return ['string', 'regex:'.self::DATE, 'date_format:Y-m-d'];
    }

    protected function converter(): CurrencyConverter
    {
        return $this->converter ??= CurrencyConverter::forUser($this->user());
    }
}

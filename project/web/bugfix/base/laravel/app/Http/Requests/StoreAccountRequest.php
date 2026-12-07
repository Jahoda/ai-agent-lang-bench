<?php

namespace App\Http\Requests;

use App\Rules\HasRate;
use Illuminate\Validation\Rule;

class StoreAccountRequest extends ApiRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['bail', $this->required(), 'string', 'regex:'.self::CATEGORY,
                Rule::unique('accounts', 'name')->where('user_id', $this->user()->id),
            ],
            'currency' => ['bail', $this->required(), 'string', 'regex:'.self::CURRENCY, new HasRate($this->converter())],
        ];
    }

    public function messages(): array
    {
        return [...parent::messages(), 'name.unique' => 'taken'];
    }
}

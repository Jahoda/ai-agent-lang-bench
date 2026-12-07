<?php

namespace App\Http\Requests;

use Illuminate\Support\Str;

class RegisterUserRequest extends ApiRequest
{
    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();

        if (is_string($email = $this->input('email'))) {
            $this->merge(['email' => Str::lower($email)]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'email' => ['bail', $this->required(), 'string', 'max:254', 'regex:/^[^@\s]+@[^@\s]+\.[^@\s]+$/D', 'unique:users,email'],
            'password' => ['bail', $this->required(), 'string', 'between:8,72'],
        ];
    }

    public function messages(): array
    {
        return [...parent::messages(), 'email.unique' => 'taken'];
    }
}

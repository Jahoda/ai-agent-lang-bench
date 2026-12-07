<?php

namespace App\Http\Requests;

class IssueTokenRequest extends ApiRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'email' => [$this->required()],
            'password' => [$this->required()],
        ];
    }
}

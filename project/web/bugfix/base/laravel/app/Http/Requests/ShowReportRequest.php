<?php

namespace App\Http\Requests;

class ShowReportRequest extends ApiRequest
{
    protected bool $requiresJsonBody = false;

    public function validationData(): array
    {
        return ['month' => $this->route('month')];
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'month' => ['regex:/^[0-9]{4}-(0[1-9]|1[0-2])$/D'],
        ];
    }

    public function month(): string
    {
        return $this->validated('month');
    }
}

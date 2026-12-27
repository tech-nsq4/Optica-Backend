<?php

namespace App\Http\Requests\Api\V1\Subscriber\Insurance;

use Illuminate\Foundation\Http\FormRequest;

class InsuranceReceivablesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'insurer_id' => ['nullable', 'integer'],
            'branch_id' => ['nullable', 'integer'],
        ];
    }
}

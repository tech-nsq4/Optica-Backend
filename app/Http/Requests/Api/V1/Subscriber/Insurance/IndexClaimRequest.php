<?php

namespace App\Http\Requests\Api\V1\Subscriber\Insurance;

use App\Enums\Subscriber\ClaimStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IndexClaimRequest extends FormRequest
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
            'status' => ['sometimes', 'nullable', Rule::enum(ClaimStatus::class)],
            'insurer' => ['sometimes', 'nullable', 'integer', Rule::exists('insurers', 'id')],
            'page' => ['sometimes', 'integer', 'min:1'],
        ];
    }
}

<?php

namespace App\Http\Requests\Api\V1\Subscriber\Insurance;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RecordPreauthorizationResponseRequest extends FormRequest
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
            'decision' => ['required', 'string', Rule::in(['approved', 'rejected'])],
            'approved_amount' => ['required_if:decision,approved', 'nullable', 'integer', 'min:1'],
            'reference' => ['required_if:decision,approved', 'nullable', 'string', 'max:120'],
            'note' => ['required_if:decision,rejected', 'nullable', 'string', 'max:500'],
        ];
    }
}

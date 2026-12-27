<?php

namespace App\Http\Requests\Api\V1\Subscriber\LensOptions;

use App\Enums\Subscriber\LensOptionKind;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IndexLensOptionRequest extends FormRequest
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
            'kind' => ['sometimes', 'nullable', Rule::enum(LensOptionKind::class)],
            'active_only' => ['sometimes', 'boolean'],
        ];
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('active_only')) {
            $this->merge([
                'active_only' => filter_var($this->input('active_only'), FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE),
            ]);
        }
    }
}

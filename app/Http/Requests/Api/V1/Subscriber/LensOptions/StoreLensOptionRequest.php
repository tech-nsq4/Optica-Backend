<?php

namespace App\Http\Requests\Api\V1\Subscriber\LensOptions;

use App\Enums\Subscriber\LensOptionKind;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreLensOptionRequest extends FormRequest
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
            'kind' => ['required', Rule::enum(LensOptionKind::class)],
            'name' => ['required', 'string', 'min:2', 'max:80'],
            'is_active' => ['sometimes', 'boolean'],
            'sort' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:1000'],
        ];
    }
}

<?php

namespace App\Http\Requests\Api\V1\Subscriber\Settings;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateBrandingSettingsRequest extends FormRequest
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
            'brand_color' => ['nullable', 'regex:/^#?[0-9A-Fa-f]{6}$/'],
            'slug' => [
                'nullable',
                'string',
                'alpha_dash',
                'min:3',
                'max:30',
                Rule::notIn(['admin', 'www', 'api', 'app']),
            ],
            'remove_logo' => ['sometimes', 'boolean'],
        ];
    }
}

<?php

namespace App\Http\Requests\Api\V1\Admin\Locations;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateCityRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'required', 'string', 'min:2', 'max:100'],
            'name_ar' => ['sometimes', 'required', 'string', 'min:2', 'max:100'],
            'slug' => [
                'sometimes',
                'required',
                'alpha_dash',
                'min:2',
                'max:50',
                Rule::unique('cities', 'slug')->ignore($this->route('city')),
            ],
            'is_active' => ['sometimes', 'boolean'],
            'sort' => ['sometimes', 'integer', 'min:0', 'max:10000'],
        ];
    }
}

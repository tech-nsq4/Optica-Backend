<?php

namespace App\Http\Requests\Api\V1\Subscriber\Categories;

use Illuminate\Foundation\Http\FormRequest;

class UpdateCategoryRequest extends FormRequest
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
            'name' => ['sometimes', 'required', 'string', 'min:2', 'max:120'],
            'name_ar' => ['sometimes', 'nullable', 'string', 'max:120'],
            'slug' => ['sometimes', 'nullable', 'string', 'alpha_dash', 'min:2', 'max:40'],
            'requires_brand' => ['sometimes', 'boolean'],
            'track_stock_default' => ['sometimes', 'boolean'],
            'sort' => ['sometimes', 'integer', 'min:0', 'max:1000'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}

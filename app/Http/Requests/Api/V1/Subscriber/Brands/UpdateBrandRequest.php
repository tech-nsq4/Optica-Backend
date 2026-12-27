<?php

namespace App\Http\Requests\Api\V1\Subscriber\Brands;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateBrandRequest extends FormRequest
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
        $subscriberId = $this->user()?->subscriber_id;
        $brand = $this->route('brand');

        return [
            'name' => [
                'sometimes',
                'required',
                'string',
                'min:1',
                'max:120',
                Rule::unique('brands', 'name')
                    ->where(fn ($query) => $query->where('subscriber_id', $subscriberId)->whereNull('deleted_at'))
                    ->ignore($brand),
            ],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('name')) {
            $this->merge([
                'name' => trim((string) $this->input('name')),
            ]);
        }
    }
}

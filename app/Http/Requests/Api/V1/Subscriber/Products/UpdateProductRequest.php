<?php

namespace App\Http\Requests\Api\V1\Subscriber\Products;

use App\Enums\Subscriber\VatCategory;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateProductRequest extends FormRequest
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
        $productId = $this->route('product');

        return [
            'category_id' => [
                'sometimes',
                'required',
                'integer',
                Rule::exists('product_categories', 'id')->where(
                    fn ($query) => $query->where('subscriber_id', $subscriberId)->whereNull('deleted_at'),
                ),
            ],
            'name' => ['sometimes', 'required', 'string', 'max:150'],
            'brand_id' => [
                'nullable',
                'integer',
                Rule::exists('brands', 'id')->where(fn ($query) => $query->where('subscriber_id', $subscriberId)->whereNull('deleted_at')),
            ],
            'brand_name' => ['nullable', 'string', 'max:120'],
            'sku' => [
                'sometimes',
                'required',
                'string',
                'max:40',
                Rule::unique('products', 'sku')
                    ->where(fn ($query) => $query->where('subscriber_id', $subscriberId))
                    ->ignore($productId),
            ],
            'barcode' => [
                'nullable',
                'string',
                'max:32',
                Rule::unique('products', 'barcode')
                    ->where(fn ($query) => $query->where('subscriber_id', $subscriberId))
                    ->ignore($productId),
            ],
            'attributes' => ['sometimes', 'nullable', 'array'],
            'cost' => ['sometimes', 'nullable', 'integer', 'min:0'],
            'price' => ['sometimes', 'required', 'integer', 'min:0'],
            'vat_category' => ['sometimes', Rule::enum(VatCategory::class)],
            'track_stock' => ['sometimes', 'boolean'],
            'made_to_order' => ['sometimes', 'boolean'],
            'min_stock' => ['sometimes', 'integer', 'min:0'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}

<?php

namespace App\Http\Requests\Api\V1\Subscriber\Products;

use App\Enums\Subscriber\VatCategory;
use App\Models\User;
use App\Services\Subscriber\CategoryService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreProductRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $user = $this->user();

        if ($user instanceof User && $user->subscriber !== null) {
            app(CategoryService::class)->ensureDefaults($user->subscriber);
        }
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $subscriberId = $this->user()?->subscriber_id;

        return [
            'category_id' => [
                'required',
                'integer',
                Rule::exists('product_categories', 'id')->where(
                    fn ($query) => $query->where('subscriber_id', $subscriberId)->whereNull('deleted_at'),
                ),
            ],
            'name' => ['required', 'string', 'max:150'],
            'brand_id' => [
                'nullable',
                'integer',
                Rule::exists('brands', 'id')->where(fn ($query) => $query->where('subscriber_id', $subscriberId)->whereNull('deleted_at')),
            ],
            'brand_name' => ['nullable', 'string', 'max:120'],
            'sku' => [
                'required',
                'string',
                'max:40',
                Rule::unique('products', 'sku')->where(fn ($query) => $query->where('subscriber_id', $subscriberId)),
            ],
            'barcode' => [
                'nullable',
                'string',
                'max:32',
                Rule::unique('products', 'barcode')->where(fn ($query) => $query->where('subscriber_id', $subscriberId)),
            ],
            'attributes' => ['nullable', 'array'],
            'cost' => ['nullable', 'integer', 'min:0'],
            'price' => ['required', 'integer', 'min:0'],
            'vat_category' => ['nullable', Rule::enum(VatCategory::class)],
            'track_stock' => ['sometimes', 'boolean'],
            'made_to_order' => ['sometimes', 'boolean'],
            'min_stock' => ['nullable', 'integer', 'min:0'],
            'opening_stock' => ['nullable', 'array'],
            'opening_stock.*.branch_id' => [
                'required_with:opening_stock',
                'integer',
                Rule::exists('branches', 'id')->where(fn ($query) => $query->where('subscriber_id', $subscriberId)->whereNull('deleted_at')),
            ],
            'opening_stock.*.qty' => ['required_with:opening_stock', 'integer', 'min:0'],
        ];
    }
}

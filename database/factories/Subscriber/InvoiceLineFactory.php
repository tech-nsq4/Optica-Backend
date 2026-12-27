<?php

namespace Database\Factories\Subscriber;

use App\Enums\Subscriber\VatCategory;
use App\Models\Subscriber\Invoice;
use App\Models\Subscriber\InvoiceLine;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<InvoiceLine>
 */
class InvoiceLineFactory extends Factory
{
    protected $model = InvoiceLine::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'invoice_id' => Invoice::factory(),
            'product_id' => null,
            'sku' => 'SKU-'.fake()->numerify('####'),
            'name' => fake()->words(2, true),
            'qty' => 1,
            'unit_price' => 10000,
            'discount' => 0,
            'taxable' => 10000,
            'vat_category' => VatCategory::Standard,
            'vat_rate' => 15,
            'vat' => 1500,
            'total' => 11500,
            'sort' => 1,
        ];
    }
}

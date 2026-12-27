<?php

namespace Database\Factories\Subscriber;

use App\Enums\Subscriber\PurchaseInvoiceStatus;
use App\Enums\Subscriber\PurchasePriceMode;
use App\Models\Subscriber\Branch;
use App\Models\Subscriber\PurchaseInvoice;
use App\Models\Subscriber\Subscriber;
use App\Models\Subscriber\Supplier;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PurchaseInvoice>
 */
class PurchaseInvoiceFactory extends Factory
{
    protected $model = PurchaseInvoice::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'subscriber_id' => Subscriber::factory(),
            'branch_id' => Branch::factory(),
            'number' => sprintf('PO-%04d', fake()->unique()->numberBetween(1, 9999)),
            'supplier_id' => Supplier::factory(),
            'supplier_invoice_no' => strtoupper(fake()->bothify('INV-####')),
            'invoice_date' => now()->toDateString(),
            'due_date' => now()->addDays(30)->toDateString(),
            'status' => PurchaseInvoiceStatus::Draft,
            'price_mode' => PurchasePriceMode::Exclusive,
            'tax_rate' => 15,
            'subtotal' => 0,
            'discount' => 0,
            'vat' => 0,
            'total' => 0,
            'paid' => 0,
            'returned' => 0,
            'items_count' => 0,
            'pieces_count' => 0,
        ];
    }

    public function posted(): static
    {
        return $this->state(fn (): array => [
            'status' => PurchaseInvoiceStatus::Posted,
            'posted_at' => now(),
        ]);
    }
}

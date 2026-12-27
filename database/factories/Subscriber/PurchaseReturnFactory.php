<?php

namespace Database\Factories\Subscriber;

use App\Models\Subscriber\PurchaseInvoice;
use App\Models\Subscriber\PurchaseReturn;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PurchaseReturn>
 */
class PurchaseReturnFactory extends Factory
{
    protected $model = PurchaseReturn::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'purchase_invoice_id' => PurchaseInvoice::factory()->posted(),
            'subscriber_id' => fn (array $attributes): int => (int) PurchaseInvoice::query()->whereKey($attributes['purchase_invoice_id'])->value('subscriber_id'),
            'branch_id' => fn (array $attributes): int => (int) PurchaseInvoice::query()->whereKey($attributes['purchase_invoice_id'])->value('branch_id'),
            'supplier_id' => fn (array $attributes): int => (int) PurchaseInvoice::query()->whereKey($attributes['purchase_invoice_id'])->value('supplier_id'),
            'number' => sprintf('PR-%04d', fake()->unique()->numberBetween(1, 9999)),
            'return_date' => now()->toDateString(),
            'subtotal' => 10_000,
            'vat' => 1_500,
            'total' => 11_500,
            'stock_cost' => 10_000,
            'refund_amount' => 0,
            'pieces_count' => 1,
        ];
    }

    public function refunded(string $method = 'cash'): static
    {
        return $this->state(fn (array $attributes): array => [
            'refund_amount' => $attributes['total'] ?? 11_500,
            'refund_method' => $method,
        ]);
    }
}

<?php

namespace Database\Factories\Subscriber;

use App\Models\Subscriber\Product;
use App\Models\Subscriber\ProductCostAssignment;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ProductCostAssignment>
 */
class ProductCostAssignmentFactory extends Factory
{
    protected $model = ProductCostAssignment::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'product_id' => Product::factory(),
            'subscriber_id' => fn (array $attributes): int => (int) Product::query()->whereKey($attributes['product_id'])->value('subscriber_id'),
            'unit_cost' => 5_000,
            'previous_cost' => null,
            'qty' => 4,
            'value' => 20_000,
            'branches' => [],
        ];
    }

    public function cancelled(): static
    {
        return $this->state(fn (): array => [
            'cancelled_at' => now(),
            'cancel_reason' => 'تكلفة خاطئة',
        ]);
    }
}

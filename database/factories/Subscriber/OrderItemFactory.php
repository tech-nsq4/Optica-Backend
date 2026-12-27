<?php

namespace Database\Factories\Subscriber;

use App\Models\Subscriber\Order;
use App\Models\Subscriber\OrderItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<OrderItem>
 */
class OrderItemFactory extends Factory
{
    protected $model = OrderItem::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'order_id' => Order::factory(),
            'product_id' => null,
            'sku' => 'FR-'.fake()->numerify('####'),
            'name' => fake()->words(3, true),
            'brand_name' => fake()->company(),
            'category_slug' => 'frame',
            'qty' => 1,
            'unit_price' => 50000,
            'sort' => 0,
        ];
    }
}

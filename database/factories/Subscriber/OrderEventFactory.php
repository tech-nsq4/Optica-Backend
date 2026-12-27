<?php

namespace Database\Factories\Subscriber;

use App\Enums\Subscriber\OrderStage;
use App\Models\Subscriber\Order;
use App\Models\Subscriber\OrderEvent;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<OrderEvent>
 */
class OrderEventFactory extends Factory
{
    protected $model = OrderEvent::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'order_id' => Order::factory(),
            'stage' => OrderStage::New,
            'user_id' => null,
            'note' => null,
        ];
    }
}

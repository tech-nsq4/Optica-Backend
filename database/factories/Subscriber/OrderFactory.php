<?php

namespace Database\Factories\Subscriber;

use App\Enums\Subscriber\OrderStage;
use App\Models\Subscriber\Branch;
use App\Models\Subscriber\Customer;
use App\Models\Subscriber\Lab;
use App\Models\Subscriber\Order;
use App\Models\Subscriber\Subscriber;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Order>
 */
class OrderFactory extends Factory
{
    protected $model = Order::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $subscriber = Subscriber::factory();

        return [
            'subscriber_id' => $subscriber,
            'branch_id' => function (array $attributes) {
                return Branch::factory()->create([
                    'subscriber_id' => $attributes['subscriber_id'],
                ])->id;
            },
            'customer_id' => function (array $attributes) {
                return Customer::factory()->create([
                    'subscriber_id' => $attributes['subscriber_id'],
                ])->id;
            },
            'invoice_id' => null,
            'lab_id' => function (array $attributes) {
                return Lab::factory()->create([
                    'subscriber_id' => $attributes['subscriber_id'],
                ])->id;
            },
            'number' => 'J-'.fake()->unique()->numerify('####'),
            'lab_ref' => null,
            'prescription_snapshot' => null,
            'seg_height' => null,
            'lab_note' => null,
            'stage' => OrderStage::New,
            'due_at' => now()->addDays(3)->toDateString(),
            'total' => 100000,
            'deposit' => 50000,
            'insurance_share' => 0,
            'notified_at' => null,
            'delivered_at' => null,
            'cashier_id' => null,
        ];
    }

    public function forSubscriber(Subscriber $subscriber): static
    {
        return $this->state(fn (): array => [
            'subscriber_id' => $subscriber->id,
        ]);
    }

    public function stage(OrderStage $stage): static
    {
        return $this->state(fn (): array => [
            'stage' => $stage,
            'delivered_at' => $stage === OrderStage::Delivered ? now() : null,
        ]);
    }
}

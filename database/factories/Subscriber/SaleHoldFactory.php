<?php

namespace Database\Factories\Subscriber;

use App\Models\Subscriber\Branch;
use App\Models\Subscriber\SaleHold;
use App\Models\Subscriber\Subscriber;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SaleHold>
 */
class SaleHoldFactory extends Factory
{
    protected $model = SaleHold::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'subscriber_id' => Subscriber::factory(),
            'branch_id' => function (array $attributes) {
                return Branch::factory()->create([
                    'subscriber_id' => $attributes['subscriber_id'],
                ])->id;
            },
            'cashier_id' => function (array $attributes) {
                return User::factory()->create([
                    'subscriber_id' => $attributes['subscriber_id'],
                ])->id;
            },
            'label' => 'Hold '.fake()->word(),
            'payload' => [
                'lines' => [],
                'discount' => 0,
            ],
        ];
    }
}

<?php

namespace Database\Factories\Subscriber;

use App\Enums\Subscriber\TransferStatus;
use App\Models\Subscriber\Branch;
use App\Models\Subscriber\Subscriber;
use App\Models\Subscriber\Transfer;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Transfer>
 */
class TransferFactory extends Factory
{
    protected $model = Transfer::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $subscriber = Subscriber::factory();

        return [
            'subscriber_id' => $subscriber,
            'number' => 'TR-'.fake()->unique()->numerify('####'),
            'from_branch_id' => function (array $attributes) {
                return Branch::factory()->create([
                    'subscriber_id' => $attributes['subscriber_id'],
                ])->id;
            },
            'to_branch_id' => function (array $attributes) {
                return Branch::factory()->create([
                    'subscriber_id' => $attributes['subscriber_id'],
                ])->id;
            },
            'status' => TransferStatus::InTransit,
            'created_by' => function (array $attributes) {
                return User::factory()->create([
                    'subscriber_id' => $attributes['subscriber_id'],
                ])->id;
            },
            'received_by' => null,
            'sent_at' => now(),
            'received_at' => null,
            'note' => null,
        ];
    }
}

<?php

namespace Database\Factories\Subscriber;

use App\Enums\Subscriber\LedgerAccountType;
use App\Models\Subscriber\LedgerAccount;
use App\Models\Subscriber\Subscriber;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<LedgerAccount>
 */
class LedgerAccountFactory extends Factory
{
    protected $model = LedgerAccount::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'subscriber_id' => Subscriber::factory(),
            'code' => (string) fake()->unique()->numerify('5###'),
            'name' => fake()->words(2, true),
            'type' => LedgerAccountType::Expense,
            'parent_id' => null,
            'treasury' => null,
            'role' => null,
            'is_group' => false,
            'is_system' => false,
            'is_active' => true,
            'sort' => 100,
        ];
    }
}

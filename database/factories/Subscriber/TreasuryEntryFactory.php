<?php

namespace Database\Factories\Subscriber;

use App\Enums\Subscriber\TreasuryAccount;
use App\Enums\Subscriber\TreasuryEntryKind;
use App\Models\Subscriber\Branch;
use App\Models\Subscriber\Subscriber;
use App\Models\Subscriber\TreasuryEntry;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TreasuryEntry>
 */
class TreasuryEntryFactory extends Factory
{
    protected $model = TreasuryEntry::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'subscriber_id' => Subscriber::factory(),
            'branch_id' => Branch::factory(),
            'entry_date' => now('Asia/Riyadh')->toDateString(),
            'kind' => TreasuryEntryKind::In,
            'account' => TreasuryAccount::Cash,
            'target_account' => null,
            'amount' => fake()->numberBetween(1_000, 100_000),
            'description' => fake()->optional()->sentence(),
            'reference' => fake()->optional()->bothify('TR-####'),
        ];
    }
}

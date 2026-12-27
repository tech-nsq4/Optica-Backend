<?php

namespace Database\Factories\Subscriber;

use App\Enums\Subscriber\BnplProvider;
use App\Models\Subscriber\Branch;
use App\Models\Subscriber\ProviderSettlement;
use App\Models\Subscriber\Subscriber;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ProviderSettlement>
 */
class ProviderSettlementFactory extends Factory
{
    protected $model = ProviderSettlement::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $gross = fake()->numberBetween(10_000, 200_000);
        $fee = (int) round($gross * 0.05);

        return [
            'subscriber_id' => Subscriber::factory(),
            'branch_id' => Branch::factory(),
            'provider' => fake()->randomElement(BnplProvider::cases()),
            'settle_date' => now('Asia/Riyadh')->toDateString(),
            'gross' => $gross,
            'fee' => $fee,
            'fee_tax' => (int) round($fee * 0.15),
            'reference' => fake()->optional()->bothify('SET-####'),
        ];
    }
}

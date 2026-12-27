<?php

namespace Database\Factories\Subscriber;

use App\Enums\Subscriber\CardNetwork;
use App\Models\Subscriber\Branch;
use App\Models\Subscriber\CardSettlement;
use App\Models\Subscriber\Subscriber;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CardSettlement>
 */
class CardSettlementFactory extends Factory
{
    protected $model = CardSettlement::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $gross = fake()->numberBetween(10_000, 200_000);
        $fee = (int) round($gross * 0.008);

        return [
            'subscriber_id' => Subscriber::factory(),
            'branch_id' => Branch::factory(),
            'network' => CardNetwork::Mada,
            'settle_date' => now('Asia/Riyadh')->toDateString(),
            'gross' => $gross,
            'fee' => $fee,
            'fee_tax' => (int) round($fee * 0.15),
            'reference' => fake()->optional()->bothify('POS-####'),
        ];
    }

    public function voided(): static
    {
        return $this->state(fn (): array => [
            'voided_at' => now(),
            'void_reason' => 'خطأ في المبلغ',
        ]);
    }
}

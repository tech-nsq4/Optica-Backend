<?php

namespace Database\Factories\Subscriber;

use App\Enums\Subscriber\FixedAssetAcquisition;
use App\Enums\Subscriber\TreasuryAccount;
use App\Models\Subscriber\Branch;
use App\Models\Subscriber\FixedAsset;
use App\Models\Subscriber\Subscriber;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<FixedAsset>
 */
class FixedAssetFactory extends Factory
{
    protected $model = FixedAsset::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'subscriber_id' => Subscriber::factory(),
            'branch_id' => Branch::factory(),
            'name' => fake()->randomElement(['جهاز فحص النظر', 'كمبيوتر الكاشير', 'أثاث المعرض', 'جهاز قص العدسات']),
            'category' => fake()->randomElement(['أجهزة', 'أثاث', 'حاسب آلي']),
            'acquisition_type' => FixedAssetAcquisition::Purchase,
            'acquired_at' => now('Asia/Riyadh')->subMonthsNoOverflow(3)->toDateString(),
            'cost' => 1_200_000,
            'vat' => 180_000,
            'salvage_value' => 0,
            'useful_life_months' => 60,
            'opening_depreciation' => 0,
            'payment_account' => TreasuryAccount::Bank,
        ];
    }

    public function existing(int $openingDepreciation = 300_000): static
    {
        return $this->state(fn (): array => [
            'acquisition_type' => FixedAssetAcquisition::Existing,
            'vat' => 0,
            'opening_depreciation' => $openingDepreciation,
            'payment_account' => null,
        ]);
    }

    public function disposed(): static
    {
        return $this->state(fn (): array => [
            'disposed_at' => now('Asia/Riyadh')->toDateString(),
            'disposal_proceeds' => 0,
            'disposal_reason' => 'تالف',
        ]);
    }

    public function voided(): static
    {
        return $this->state(fn (): array => [
            'voided_at' => now(),
            'void_reason' => 'تسجيل بالخطأ',
        ]);
    }
}

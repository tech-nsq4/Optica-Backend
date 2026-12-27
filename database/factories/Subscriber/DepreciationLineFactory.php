<?php

namespace Database\Factories\Subscriber;

use App\Models\Subscriber\Branch;
use App\Models\Subscriber\DepreciationLine;
use App\Models\Subscriber\DepreciationRun;
use App\Models\Subscriber\FixedAsset;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DepreciationLine>
 */
class DepreciationLineFactory extends Factory
{
    protected $model = DepreciationLine::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'depreciation_run_id' => DepreciationRun::factory(),
            'fixed_asset_id' => FixedAsset::factory(),
            'branch_id' => Branch::factory(),
            'amount' => 20_000,
        ];
    }
}

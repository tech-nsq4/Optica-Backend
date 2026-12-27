<?php

namespace Database\Factories\Shared;

use App\Models\Shared\VatRate;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<VatRate>
 */
class VatRateFactory extends Factory
{
    protected $model = VatRate::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'rate' => 15.00,
            'effective_from' => now()->toDateString(),
            'created_by_admin_id' => null,
        ];
    }
}

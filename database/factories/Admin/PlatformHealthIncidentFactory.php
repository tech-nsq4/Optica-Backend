<?php

namespace Database\Factories\Admin;

use App\Enums\Admin\HealthCheckStatus;
use App\Models\Admin\PlatformHealthIncident;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PlatformHealthIncident>
 */
class PlatformHealthIncidentFactory extends Factory
{
    protected $model = PlatformHealthIncident::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'occurred_on' => now()->subDays(fake()->numberBetween(1, 60))->toDateString(),
            'severity' => fake()->randomElement([
                HealthCheckStatus::Warn,
                HealthCheckStatus::Danger,
            ]),
            'title' => fake()->sentence(6),
            'detail' => fake()->sentence(12),
        ];
    }
}

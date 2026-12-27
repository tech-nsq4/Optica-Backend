<?php

namespace Database\Factories\Shared;

use App\Enums\Shared\PlanPricing;
use App\Models\Shared\Plan;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Plan>
 */
class PlanFactory extends Factory
{
    protected $model = Plan::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = fake()->unique()->words(2, true);

        return [
            'name' => Str::title($name),
            'name_ar' => $name,
            'slug' => Str::slug($name),
            'price' => 24900,
            'pricing' => PlanPricing::Flat,
            'branch_limit' => 1,
            'user_limit' => 3,
            'sms_quota' => 500,
            'features' => ['pos' => true],
            'is_public' => true,
            'sort' => 1,
            'is_active' => true,
        ];
    }
}

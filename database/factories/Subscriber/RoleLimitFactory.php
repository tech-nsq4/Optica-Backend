<?php

namespace Database\Factories\Subscriber;

use App\Models\Subscriber\Role;
use App\Models\Subscriber\RoleLimit;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<RoleLimit>
 */
class RoleLimitFactory extends Factory
{
    protected $model = RoleLimit::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'role_id' => Role::factory(),
            'max_discount_pct' => 10,
            'max_return_amount' => 0,
            'invoice_days' => 7,
        ];
    }
}

<?php

namespace Database\Factories\Subscriber;

use App\Models\Subscriber\Role;
use App\Models\Subscriber\Subscriber;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Role>
 */
class RoleFactory extends Factory
{
    protected $model = Role::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'subscriber_id' => Subscriber::factory(),
            'key' => null,
            'name' => 'دور '.fake()->unique()->word(),
            'description' => fake()->sentence(),
            'is_system' => false,
            'permissions' => ['dashboard.view', 'customers.view'],
        ];
    }
}

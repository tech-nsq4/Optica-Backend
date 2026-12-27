<?php

namespace Database\Factories\Admin;

use App\Enums\Admin\AdminRole;
use App\Models\Admin\Admin;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;

/**
 * @extends Factory<Admin>
 */
class AdminFactory extends Factory
{
    protected $model = Admin::class;

    protected static ?string $password = null;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'password' => static::$password ??= Hash::make('password'),
            'role' => AdminRole::PlatformOwner,
            'two_factor_secret' => null,
            'two_factor_confirmed_at' => null,
            'two_factor_required' => true,
            'is_active' => true,
            'last_login_at' => null,
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes): array => [
            'is_active' => false,
        ]);
    }

    public function support(): static
    {
        return $this->state(fn (array $attributes): array => [
            'role' => AdminRole::Support,
        ]);
    }

    public function finance(): static
    {
        return $this->state(fn (array $attributes): array => [
            'role' => AdminRole::Finance,
        ]);
    }

    public function developer(): static
    {
        return $this->state(fn (array $attributes): array => [
            'role' => AdminRole::DeveloperReadonly,
        ]);
    }
}

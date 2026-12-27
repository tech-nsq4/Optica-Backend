<?php

namespace Database\Factories\Subscriber;

use App\Models\Subscriber\UserPermissionOverride;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<UserPermissionOverride>
 */
class UserPermissionOverrideFactory extends Factory
{
    protected $model = UserPermissionOverride::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'permission' => 'returns.create',
            'effect' => 'allow',
        ];
    }
}

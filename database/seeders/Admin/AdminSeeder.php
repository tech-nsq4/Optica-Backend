<?php

namespace Database\Seeders\Admin;

use App\Enums\Admin\AdminRole;
use App\Models\Admin\Admin;
use Illuminate\Database\Seeder;

class AdminSeeder extends Seeder
{
    /**
     * Seed the initial platform admin account.
     *
     * Idempotent: does not overwrite an existing admin with the same email.
     */
    public function run(): void
    {
        $email = env('ADMIN_EMAIL');
        $password = env('ADMIN_PASSWORD');

        if (! filled($email) || ! filled($password)) {
            if ($this->command !== null) {
                $this->command->warn('Skipping AdminSeeder: set ADMIN_EMAIL and ADMIN_PASSWORD in your environment.');
            }

            return;
        }

        if (Admin::query()->where('email', $email)->exists()) {
            if ($this->command !== null) {
                $this->command->info("Admin [{$email}] already exists. Skipping create.");
            }

            return;
        }

        Admin::query()->create([
            'name' => env('ADMIN_NAME', 'Platform Admin'),
            'email' => $email,
            'password' => $password,
            'role' => AdminRole::PlatformOwner,
            'two_factor_secret' => null,
            'two_factor_confirmed_at' => null,
            'two_factor_required' => true,
            'is_active' => true,
        ]);
    }
}

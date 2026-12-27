<?php

namespace Database\Factories\Subscriber;

use App\Enums\Shared\SubscriberStatus;
use App\Models\Subscriber\Subscriber;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Subscriber>
 */
class SubscriberFactory extends Factory
{
    protected $model = Subscriber::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = 'Shop '.fake()->unique()->company();

        return [
            'name' => $name,
            'name_en' => $name,
            'slug' => Str::slug($name).'-'.fake()->unique()->numerify('###'),
            'vat_number' => null,
            'cr_number' => null,
            'city' => fake()->city(),
            'owner_name' => fake()->name(),
            'owner_phone' => '5'.fake()->numerify('########'),
            'owner_email' => fake()->safeEmail(),
            'status' => SubscriberStatus::Trial,
            'trial_ends_at' => now()->addDays(14),
            'suspended_at' => null,
            'suspend_reason' => null,
            'last_activity_at' => null,
        ];
    }

    public function active(): static
    {
        return $this->state(fn (): array => [
            'status' => SubscriberStatus::Active,
            'trial_ends_at' => null,
        ]);
    }

    public function withAutoJournal(): static
    {
        return $this->state(fn (): array => [
            'auto_journal_started_at' => now(),
        ]);
    }

    public function suspended(): static
    {
        return $this->state(fn (): array => [
            'status' => SubscriberStatus::Suspended,
            'suspended_at' => now(),
            'suspend_reason' => 'non_payment',
        ]);
    }
}

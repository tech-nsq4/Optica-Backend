<?php

namespace Database\Factories\Subscriber;

use App\Enums\Subscriber\TreasuryAccount;
use App\Models\Subscriber\Branch;
use App\Models\Subscriber\EmployeeAdvance;
use App\Models\Subscriber\Subscriber;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<EmployeeAdvance>
 */
class EmployeeAdvanceFactory extends Factory
{
    protected $model = EmployeeAdvance::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'subscriber_id' => Subscriber::factory(),
            'branch_id' => Branch::factory(),
            'user_id' => User::factory(),
            'advance_date' => now('Asia/Riyadh')->toDateString(),
            'amount' => fake()->numberBetween(10_000, 100_000),
            'account' => TreasuryAccount::Cash,
            'notes' => fake()->optional()->sentence(3),
        ];
    }

    public function voided(): static
    {
        return $this->state(fn (): array => [
            'voided_at' => now(),
            'void_reason' => 'خطأ في المبلغ',
        ]);
    }
}

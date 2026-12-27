<?php

namespace Database\Factories\Subscriber;

use App\Enums\Subscriber\ExpenseCategory;
use App\Enums\Subscriber\ExpensePaymentMethod;
use App\Models\Subscriber\Branch;
use App\Models\Subscriber\Expense;
use App\Models\Subscriber\Subscriber;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Expense>
 */
class ExpenseFactory extends Factory
{
    protected $model = Expense::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $amount = fake()->numberBetween(5_000, 500_000);
        $tax = (int) round($amount * 0.15);

        return [
            'subscriber_id' => Subscriber::factory(),
            'branch_id' => Branch::factory(),
            'expense_date' => now('Asia/Riyadh')->toDateString(),
            'category' => fake()->randomElement(ExpenseCategory::cases()),
            'description' => fake()->optional()->sentence(),
            'amount' => $amount,
            'tax' => $tax,
            'total' => $amount + $tax,
            'method' => fake()->randomElement(ExpensePaymentMethod::cases()),
            'reference' => fake()->optional()->bothify('EXP-####'),
        ];
    }

    public function configure(): static
    {
        return $this->afterMaking(function (Expense $expense): void {
            if ($expense->branch_id === null || $expense->subscriber_id === null) {
                return;
            }

            $branch = Branch::query()->find($expense->branch_id);

            if ($branch !== null && (int) $branch->subscriber_id !== (int) $expense->subscriber_id) {
                $expense->branch_id = Branch::factory()->create([
                    'subscriber_id' => $expense->subscriber_id,
                ])->id;
            }
        });
    }
}

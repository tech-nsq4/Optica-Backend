<?php

namespace Database\Factories\Subscriber;

use App\Models\Subscriber\BankReconciliation;
use App\Models\Subscriber\BankStatementLine;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<BankStatementLine>
 */
class BankStatementLineFactory extends Factory
{
    protected $model = BankStatementLine::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'bank_reconciliation_id' => BankReconciliation::factory(),
            'line_date' => now('Asia/Riyadh')->subMonthNoOverflow()->startOfMonth()->addDays(4)->toDateString(),
            'description' => fake()->randomElement(['إيداع نقدي', 'تحويل وارد', 'رسوم بنكية', 'تسوية مدى']),
            'reference' => fake()->optional()->bothify('TRX-#####'),
            'amount' => fake()->numberBetween(-50_000, 200_000),
        ];
    }
}

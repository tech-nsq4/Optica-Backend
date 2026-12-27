<?php

namespace Database\Factories\Subscriber;

use App\Models\Subscriber\BankReconciliation;
use App\Models\Subscriber\LedgerAccount;
use App\Models\Subscriber\Subscriber;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<BankReconciliation>
 */
class BankReconciliationFactory extends Factory
{
    protected $model = BankReconciliation::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $month = now('Asia/Riyadh')->subMonthNoOverflow();

        return [
            'subscriber_id' => Subscriber::factory(),
            'account_id' => LedgerAccount::factory(),
            'month' => $month->format('Y-m'),
            'period_from' => $month->copy()->startOfMonth()->toDateString(),
            'period_to' => $month->copy()->endOfMonth()->toDateString(),
            'statement_opening' => 0,
            'statement_closing' => 0,
            'status' => BankReconciliation::STATUS_OPEN,
        ];
    }

    public function closed(): static
    {
        return $this->state(fn (): array => [
            'status' => BankReconciliation::STATUS_CLOSED,
            'closed_at' => now(),
            'book_balance' => 0,
            'outstanding_deposits' => 0,
            'outstanding_withdrawals' => 0,
        ]);
    }
}

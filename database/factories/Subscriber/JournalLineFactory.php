<?php

namespace Database\Factories\Subscriber;

use App\Models\Subscriber\JournalEntry;
use App\Models\Subscriber\JournalLine;
use App\Models\Subscriber\LedgerAccount;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<JournalLine>
 */
class JournalLineFactory extends Factory
{
    protected $model = JournalLine::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'journal_entry_id' => JournalEntry::factory(),
            'account_id' => LedgerAccount::factory(),
            'branch_id' => null,
            'debit' => 10000,
            'credit' => 0,
            'description' => null,
            'employee' => null,
            'sort' => 0,
        ];
    }
}

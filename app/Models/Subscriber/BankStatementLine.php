<?php

namespace App\Models\Subscriber;

use Database\Factories\Subscriber\BankStatementLineFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'bank_reconciliation_id',
    'line_date',
    'description',
    'reference',
    'amount',
    'journal_line_id',
    'match_type',
    'matched_by',
    'matched_at',
    'sort',
])]
class BankStatementLine extends Model
{
    /** @use HasFactory<BankStatementLineFactory> */
    use HasFactory;

    public const MATCH_AUTO = 'auto';

    public const MATCH_MANUAL = 'manual';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'line_date' => 'date',
            'amount' => 'integer',
            'matched_at' => 'datetime',
            'sort' => 'integer',
        ];
    }

    protected static function newFactory(): BankStatementLineFactory
    {
        return BankStatementLineFactory::new();
    }

    /**
     * @return BelongsTo<BankReconciliation, $this>
     */
    public function reconciliation(): BelongsTo
    {
        return $this->belongsTo(BankReconciliation::class, 'bank_reconciliation_id');
    }

    /**
     * @return BelongsTo<JournalLine, $this>
     */
    public function journalLine(): BelongsTo
    {
        return $this->belongsTo(JournalLine::class);
    }
}

<?php

namespace App\Models\Subscriber;

use App\Models\User;
use Database\Factories\Subscriber\BankReconciliationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'subscriber_id',
    'account_id',
    'month',
    'period_from',
    'period_to',
    'statement_opening',
    'statement_closing',
    'original_filename',
    'status',
    'book_balance',
    'outstanding_deposits',
    'outstanding_withdrawals',
    'created_by',
    'closed_at',
    'closed_by',
])]
class BankReconciliation extends Model
{
    /** @use HasFactory<BankReconciliationFactory> */
    use HasFactory;

    public const STATUS_OPEN = 'open';

    public const STATUS_CLOSED = 'closed';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'period_from' => 'date',
            'period_to' => 'date',
            'statement_opening' => 'integer',
            'statement_closing' => 'integer',
            'book_balance' => 'integer',
            'outstanding_deposits' => 'integer',
            'outstanding_withdrawals' => 'integer',
            'closed_at' => 'datetime',
        ];
    }

    protected static function newFactory(): BankReconciliationFactory
    {
        return BankReconciliationFactory::new();
    }

    public function isClosed(): bool
    {
        return $this->status === self::STATUS_CLOSED;
    }

    /**
     * @return BelongsTo<LedgerAccount, $this>
     */
    public function account(): BelongsTo
    {
        return $this->belongsTo(LedgerAccount::class, 'account_id');
    }

    /**
     * @return HasMany<BankStatementLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(BankStatementLine::class)->orderBy('line_date')->orderBy('sort')->orderBy('id');
    }

    /**
     * @return HasMany<BankClearedLine, $this>
     */
    public function clearedLines(): HasMany
    {
        return $this->hasMany(BankClearedLine::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function closer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }
}

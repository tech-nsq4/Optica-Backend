<?php

namespace App\Models\Subscriber;

use App\Enums\Subscriber\TreasuryAccount;
use App\Enums\Subscriber\TreasuryEntryKind;
use App\Models\User;
use Database\Factories\Subscriber\TreasuryEntryFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'subscriber_id',
    'branch_id',
    'entry_date',
    'kind',
    'account',
    'target_account',
    'counter_account_id',
    'amount',
    'description',
    'reference',
    'created_by',
])]
class TreasuryEntry extends Model
{
    /** @use HasFactory<TreasuryEntryFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'entry_date' => 'date',
            'kind' => TreasuryEntryKind::class,
            'account' => TreasuryAccount::class,
            'target_account' => TreasuryAccount::class,
            'amount' => 'integer',
        ];
    }

    protected static function newFactory(): TreasuryEntryFactory
    {
        return TreasuryEntryFactory::new();
    }

    /**
     * @return BelongsTo<Subscriber, $this>
     */
    public function subscriber(): BelongsTo
    {
        return $this->belongsTo(Subscriber::class);
    }

    /**
     * @return BelongsTo<Branch, $this>
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /**
     * @return BelongsTo<LedgerAccount, $this>
     */
    public function counterAccount(): BelongsTo
    {
        return $this->belongsTo(LedgerAccount::class, 'counter_account_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}

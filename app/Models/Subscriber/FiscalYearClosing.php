<?php

namespace App\Models\Subscriber;

use App\Models\User;
use Database\Factories\Subscriber\FiscalYearClosingFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'subscriber_id',
    'year',
    'closed_through',
    'net_profit',
    'closed_by',
    'closed_at',
    'reopened_at',
    'reopened_by',
    'reopen_reason',
])]
class FiscalYearClosing extends Model
{
    /** @use HasFactory<FiscalYearClosingFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'year' => 'integer',
            'closed_through' => 'date',
            'net_profit' => 'integer',
            'closed_at' => 'datetime',
            'reopened_at' => 'datetime',
        ];
    }

    protected static function newFactory(): FiscalYearClosingFactory
    {
        return FiscalYearClosingFactory::new();
    }

    public function isActive(): bool
    {
        return $this->reopened_at === null;
    }

    /**
     * @return BelongsTo<Subscriber, $this>
     */
    public function subscriber(): BelongsTo
    {
        return $this->belongsTo(Subscriber::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function closer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function reopener(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reopened_by');
    }

    /**
     * @return HasMany<JournalEntry, $this>
     */
    public function entries(): HasMany
    {
        return $this->hasMany(JournalEntry::class, 'source_id')
            ->where('source_type', 'year_closing')
            ->orderBy('id');
    }
}

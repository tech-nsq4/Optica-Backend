<?php

namespace App\Models\Subscriber;

use App\Models\User;
use Database\Factories\Subscriber\JournalTemplateFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A ready journal entry the accountant loads into the manual entry form.
 *
 * @property list<array{account_id: int, side: string, amount: int|null, description: string|null}> $lines
 */
#[Fillable([
    'subscriber_id',
    'name',
    'notes',
    'lines',
    'created_by',
])]
class JournalTemplate extends Model
{
    /** @use HasFactory<JournalTemplateFactory> */
    use HasFactory;

    public const SIDE_DEBIT = 'debit';

    public const SIDE_CREDIT = 'credit';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'lines' => 'array',
        ];
    }

    protected static function newFactory(): JournalTemplateFactory
    {
        return JournalTemplateFactory::new();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}

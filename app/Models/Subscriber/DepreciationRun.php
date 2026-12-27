<?php

namespace App\Models\Subscriber;

use App\Models\User;
use Database\Factories\Subscriber\DepreciationRunFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'subscriber_id',
    'month',
    'period_to',
    'total',
    'created_by',
    'cancelled_at',
    'cancelled_by',
    'cancel_reason',
])]
class DepreciationRun extends Model
{
    /** @use HasFactory<DepreciationRunFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'period_to' => 'date',
            'total' => 'integer',
            'cancelled_at' => 'datetime',
        ];
    }

    protected static function newFactory(): DepreciationRunFactory
    {
        return DepreciationRunFactory::new();
    }

    public function isCancelled(): bool
    {
        return $this->cancelled_at !== null;
    }

    /**
     * @return HasMany<DepreciationLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(DepreciationLine::class)->orderBy('id');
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
    public function canceller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }
}

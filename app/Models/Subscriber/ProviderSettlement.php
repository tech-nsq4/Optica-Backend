<?php

namespace App\Models\Subscriber;

use App\Enums\Subscriber\BnplProvider;
use App\Models\User;
use Database\Factories\Subscriber\ProviderSettlementFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'subscriber_id',
    'branch_id',
    'provider',
    'settle_date',
    'gross',
    'fee',
    'fee_tax',
    'reference',
    'voided_at',
    'void_reason',
    'created_by',
])]
class ProviderSettlement extends Model
{
    /** @use HasFactory<ProviderSettlementFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'provider' => BnplProvider::class,
            'settle_date' => 'date',
            'gross' => 'integer',
            'fee' => 'integer',
            'fee_tax' => 'integer',
            'voided_at' => 'datetime',
        ];
    }

    protected static function newFactory(): ProviderSettlementFactory
    {
        return ProviderSettlementFactory::new();
    }

    public function netToBank(): int
    {
        return max(0, (int) $this->gross - (int) $this->fee - (int) $this->fee_tax);
    }

    public function isVoided(): bool
    {
        return $this->voided_at !== null;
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
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}

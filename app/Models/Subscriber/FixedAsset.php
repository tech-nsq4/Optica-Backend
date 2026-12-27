<?php

namespace App\Models\Subscriber;

use App\Enums\Subscriber\FixedAssetAcquisition;
use App\Enums\Subscriber\TreasuryAccount;
use App\Models\User;
use Database\Factories\Subscriber\FixedAssetFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'subscriber_id',
    'branch_id',
    'name',
    'category',
    'acquisition_type',
    'acquired_at',
    'cost',
    'vat',
    'salvage_value',
    'useful_life_months',
    'opening_depreciation',
    'payment_account',
    'reference',
    'notes',
    'created_by',
    'disposed_at',
    'disposal_proceeds',
    'disposal_vat',
    'disposal_account',
    'disposal_reason',
    'disposed_by',
    'voided_at',
    'void_reason',
    'voided_by',
])]
class FixedAsset extends Model
{
    /** @use HasFactory<FixedAssetFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'acquisition_type' => FixedAssetAcquisition::class,
            'acquired_at' => 'date',
            'cost' => 'integer',
            'vat' => 'integer',
            'salvage_value' => 'integer',
            'useful_life_months' => 'integer',
            'opening_depreciation' => 'integer',
            'payment_account' => TreasuryAccount::class,
            'disposed_at' => 'date',
            'disposal_proceeds' => 'integer',
            'disposal_vat' => 'integer',
            'disposal_account' => TreasuryAccount::class,
            'voided_at' => 'datetime',
        ];
    }

    protected static function newFactory(): FixedAssetFactory
    {
        return FixedAssetFactory::new();
    }

    public function isVoided(): bool
    {
        return $this->voided_at !== null;
    }

    public function isDisposed(): bool
    {
        return $this->disposed_at !== null;
    }

    /**
     * Amount spread over the useful life: cost minus salvage value minus depreciation carried in from before.
     */
    public function depreciableBase(): int
    {
        return max(0, (int) $this->cost - (int) $this->salvage_value - (int) $this->opening_depreciation);
    }

    /**
     * Opening depreciation plus live depreciation runs; needs the `run_depreciation` sum loaded.
     */
    public function accumulatedDepreciation(): int
    {
        return (int) $this->opening_depreciation + (int) ($this->run_depreciation ?? 0);
    }

    public function bookValue(): int
    {
        return (int) $this->cost - $this->accumulatedDepreciation();
    }

    public function status(): string
    {
        return match (true) {
            $this->isVoided() => 'voided',
            $this->isDisposed() => 'disposed',
            $this->accumulatedDepreciation() >= (int) $this->cost - (int) $this->salvage_value => 'fully_depreciated',
            default => 'active',
        };
    }

    /**
     * @return BelongsTo<Branch, $this>
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class)->withTrashed();
    }

    /**
     * @return HasMany<DepreciationLine, $this>
     */
    public function depreciationLines(): HasMany
    {
        return $this->hasMany(DepreciationLine::class);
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
    public function disposer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'disposed_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function voider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'voided_by');
    }
}

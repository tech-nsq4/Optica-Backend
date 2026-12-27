<?php

namespace App\Models\Subscriber;

use App\Enums\Subscriber\TreasuryAccount;
use App\Models\User;
use Database\Factories\Subscriber\VatReturnFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'subscriber_id',
    'period_from',
    'period_to',
    'output_vat',
    'input_vat',
    'net_vat',
    'closed_by',
    'closed_at',
    'paid_at',
    'payment_account',
    'payment_reference',
    'paid_by',
    'cancelled_at',
    'cancelled_by',
    'cancel_reason',
])]
class VatReturn extends Model
{
    /** @use HasFactory<VatReturnFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'period_from' => 'date',
            'period_to' => 'date',
            'output_vat' => 'integer',
            'input_vat' => 'integer',
            'net_vat' => 'integer',
            'closed_at' => 'datetime',
            'paid_at' => 'date',
            'payment_account' => TreasuryAccount::class,
            'cancelled_at' => 'datetime',
        ];
    }

    protected static function newFactory(): VatReturnFactory
    {
        return VatReturnFactory::new();
    }

    public function status(): string
    {
        return match (true) {
            $this->cancelled_at !== null => 'cancelled',
            $this->paid_at !== null => 'paid',
            default => 'closed',
        };
    }

    /**
     * @return BelongsTo<Subscriber, $this>
     */
    public function subscriber(): BelongsTo
    {
        return $this->belongsTo(Subscriber::class);
    }

    /**
     * @return HasMany<VatReturnLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(VatReturnLine::class)->orderBy('branch_id');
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
    public function payer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'paid_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function canceller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }
}

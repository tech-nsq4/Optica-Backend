<?php

namespace App\Models\Admin;

use App\Enums\Admin\SubscriptionInvoiceStatus;
use App\Models\Subscriber\Subscriber;
use App\Models\Subscriber\Subscription;
use Database\Factories\Admin\SubscriptionInvoiceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable([
    'subscriber_id',
    'subscription_id',
    'number',
    'period_start',
    'period_end',
    'period_label',
    'pretax_amount',
    'tax_amount',
    'total_amount',
    'currency',
    'payment_method',
    'payment_method_label',
    'card_last4',
    'status',
    'attempt_count',
    'max_attempts',
    'last_attempt_at',
    'due_at',
    'paid_at',
    'failure_reason',
    'payment_link_url',
])]
class SubscriptionInvoice extends Model
{
    /** @use HasFactory<SubscriptionInvoiceFactory> */
    use HasFactory, SoftDeletes;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'period_start' => 'date',
            'period_end' => 'date',
            'pretax_amount' => 'integer',
            'tax_amount' => 'integer',
            'total_amount' => 'integer',
            'status' => SubscriptionInvoiceStatus::class,
            'attempt_count' => 'integer',
            'max_attempts' => 'integer',
            'last_attempt_at' => 'datetime',
            'due_at' => 'datetime',
            'paid_at' => 'datetime',
        ];
    }

    protected static function newFactory(): SubscriptionInvoiceFactory
    {
        return SubscriptionInvoiceFactory::new();
    }

    /**
     * @return BelongsTo<Subscriber, $this>
     */
    public function subscriber(): BelongsTo
    {
        return $this->belongsTo(Subscriber::class);
    }

    /**
     * @return BelongsTo<Subscription, $this>
     */
    public function subscription(): BelongsTo
    {
        return $this->belongsTo(Subscription::class);
    }

    /**
     * @return HasMany<SubscriptionPayment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(SubscriptionPayment::class);
    }

    public function overdueDays(): ?int
    {
        if ($this->status !== SubscriptionInvoiceStatus::Failed || $this->due_at === null) {
            return null;
        }

        return (int) max(0, $this->due_at->diffInDays(now()));
    }

    public function canRetry(): bool
    {
        return $this->status === SubscriptionInvoiceStatus::Failed
            && $this->attempt_count < $this->max_attempts;
    }
}

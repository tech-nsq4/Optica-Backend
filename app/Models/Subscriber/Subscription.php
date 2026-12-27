<?php

namespace App\Models\Subscriber;

use App\Enums\Shared\SubscriptionStatus;
use App\Models\Admin\Admin;
use App\Models\Shared\Plan;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable([
    'subscriber_id',
    'plan_id',
    'status',
    'monthly_amount',
    'branch_count',
    'discount_pct',
    'billing_period',
    'start_mode',
    'starts_at',
    'renews_at',
    'trial_ends_at',
    'cancel_requested_at',
    'cancels_at',
    'cancel_reason',
    'created_by_admin_id',
])]
class Subscription extends Model
{
    use SoftDeletes;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => SubscriptionStatus::class,
            'monthly_amount' => 'integer',
            'branch_count' => 'integer',
            'discount_pct' => 'decimal:2',
            'starts_at' => 'datetime',
            'renews_at' => 'datetime',
            'trial_ends_at' => 'datetime',
            'cancel_requested_at' => 'datetime',
            'cancels_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Subscriber, $this>
     */
    public function subscriber(): BelongsTo
    {
        return $this->belongsTo(Subscriber::class);
    }

    /**
     * @return BelongsTo<Plan, $this>
     */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    /**
     * @return BelongsTo<Admin, $this>
     */
    public function createdByAdmin(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'created_by_admin_id');
    }
}

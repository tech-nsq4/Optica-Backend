<?php

namespace App\Models\Shared;

use App\Enums\Shared\PlanPricing;
use App\Models\Subscriber\Subscription;
use Database\Factories\Shared\PlanFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable([
    'name',
    'name_ar',
    'slug',
    'price',
    'pricing',
    'branch_limit',
    'user_limit',
    'sms_quota',
    'features',
    'is_public',
    'sort',
    'is_active',
])]
class Plan extends Model
{
    /** @use HasFactory<PlanFactory> */
    use HasFactory, SoftDeletes;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'price' => 'integer',
            'pricing' => PlanPricing::class,
            'branch_limit' => 'integer',
            'user_limit' => 'integer',
            'sms_quota' => 'integer',
            'features' => 'array',
            'is_public' => 'boolean',
            'sort' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    protected static function newFactory(): PlanFactory
    {
        return PlanFactory::new();
    }

    /**
     * @return HasMany<Subscription, $this>
     */
    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class);
    }
}

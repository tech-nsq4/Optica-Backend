<?php

namespace App\Models\Subscriber;

use App\Enums\Shared\SubscriberStatus;
use App\Models\Shared\Area;
use App\Models\Shared\City;
use App\Models\User;
use Database\Factories\Subscriber\SubscriberFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable([
    'name',
    'name_en',
    'slug',
    'vat_number',
    'cr_number',
    'activity',
    'moh_license',
    'brand_color',
    'logo_path',
    'city',
    'city_id',
    'area_id',
    'owner_name',
    'owner_phone',
    'owner_email',
    'status',
    'trial_ends_at',
    'suspended_at',
    'suspend_reason',
    'last_activity_at',
    'auto_journal_started_at',
])]
class Subscriber extends Model
{
    /** @use HasFactory<SubscriberFactory> */
    use HasFactory, SoftDeletes;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => SubscriberStatus::class,
            'trial_ends_at' => 'datetime',
            'suspended_at' => 'datetime',
            'last_activity_at' => 'datetime',
            'auto_journal_started_at' => 'datetime',
        ];
    }

    protected static function newFactory(): SubscriberFactory
    {
        return SubscriberFactory::new();
    }

    /**
     * City catalog relation (attribute `city` remains the denormalized display name).
     *
     * @return BelongsTo<City, $this>
     */
    public function cityLocation(): BelongsTo
    {
        return $this->belongsTo(City::class, 'city_id');
    }

    /**
     * @return BelongsTo<Area, $this>
     */
    public function area(): BelongsTo
    {
        return $this->belongsTo(Area::class);
    }

    /**
     * @return HasOne<Subscription, $this>
     */
    public function subscription(): HasOne
    {
        return $this->hasOne(Subscription::class);
    }

    /**
     * @return HasMany<Branch, $this>
     */
    public function branches(): HasMany
    {
        return $this->hasMany(Branch::class);
    }

    /**
     * @return HasMany<User, $this>
     */
    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    /**
     * @return HasMany<Brand, $this>
     */
    public function brands(): HasMany
    {
        return $this->hasMany(Brand::class);
    }

    /**
     * @return HasMany<Category, $this>
     */
    public function categories(): HasMany
    {
        return $this->hasMany(Category::class);
    }

    /**
     * @return HasMany<Customer, $this>
     */
    public function customers(): HasMany
    {
        return $this->hasMany(Customer::class);
    }

    /**
     * @return HasMany<Product, $this>
     */
    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }

    /**
     * @return HasMany<SubscriberSetting, $this>
     */
    public function settings(): HasMany
    {
        return $this->hasMany(SubscriberSetting::class);
    }
}

<?php

namespace App\Models\Subscriber;

use App\Enums\Subscriber\CustomerGender;
use App\Enums\Subscriber\CustomerIdentityType;
use App\Enums\Subscriber\InvoiceType;
use App\Enums\Subscriber\PreferredChannel;
use Database\Factories\Subscriber\CustomerFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable([
    'subscriber_id',
    'name',
    'phone',
    'national_id',
    'identity_type',
    'nationality',
    'birth_date',
    'gender',
    'preferred_channel',
    'is_business',
    'vat_number',
    'cr_number',
    'address',
    'marketing_consent',
    'health_data_consent',
    'last_branch_id',
    'total_purchases',
    'archived_at',
])]
class Customer extends Model
{
    /** @use HasFactory<CustomerFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'identity_type' => CustomerIdentityType::class,
            'birth_date' => 'date',
            'gender' => CustomerGender::class,
            'preferred_channel' => PreferredChannel::class,
            'is_business' => 'boolean',
            'address' => 'array',
            'marketing_consent' => 'boolean',
            'health_data_consent' => 'boolean',
            'total_purchases' => 'integer',
            'archived_at' => 'datetime',
        ];
    }

    protected static function newFactory(): CustomerFactory
    {
        return CustomerFactory::new();
    }

    /**
     * @param  Builder<Customer>  $query
     * @return Builder<Customer>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->whereNull('archived_at');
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
    public function lastBranch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'last_branch_id');
    }

    /**
     * @return HasMany<CustomerInsurance, $this>
     */
    public function insurances(): HasMany
    {
        return $this->hasMany(CustomerInsurance::class);
    }

    /**
     * Latest insurance row (history is append-only).
     *
     * @return HasOne<CustomerInsurance, $this>
     */
    public function currentInsurance(): HasOne
    {
        return $this->hasOne(CustomerInsurance::class)->latestOfMany();
    }

    /**
     * @return HasMany<Invoice, $this>
     */
    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    /**
     * @return HasMany<Prescription, $this>
     */
    public function prescriptions(): HasMany
    {
        return $this->hasMany(Prescription::class);
    }

    /**
     * @return HasMany<Order, $this>
     */
    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    /**
     * Sum of insurance_share on sale invoices issued in the given calendar year (halalas).
     */
    public function usedInsuranceThisYear(?int $year = null): int
    {
        $year ??= (int) now()->year;

        return (int) $this->invoices()
            ->where('type', InvoiceType::Sale)
            ->whereYear('issued_at', $year)
            ->sum('insurance_share');
    }

    /**
     * Remaining optical cap for the current insurance policy (halalas).
     */
    public function remainingOpticalCap(?int $year = null): ?int
    {
        $cap = $this->currentInsurance?->optical_cap;
        if ($cap === null) {
            return null;
        }

        return max(0, (int) $cap - $this->usedInsuranceThisYear($year));
    }
}

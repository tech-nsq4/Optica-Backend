<?php

namespace App\Models\Subscriber;

use App\Models\Shared\Insurer;
use Carbon\CarbonInterface;
use Database\Factories\Subscriber\CustomerInsuranceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'customer_id',
    'insurer_id',
    'policy_no',
    'member_no',
    'class',
    'optical_cap',
    'starts_at',
    'expires_at',
])]
class CustomerInsurance extends Model
{
    /** @use HasFactory<CustomerInsuranceFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'optical_cap' => 'integer',
            'starts_at' => 'date',
            'expires_at' => 'date',
        ];
    }

    protected static function newFactory(): CustomerInsuranceFactory
    {
        return CustomerInsuranceFactory::new();
    }

    public function isValid(?CarbonInterface $on = null): bool
    {
        $on ??= now();

        if ($this->starts_at !== null && $this->starts_at->isAfter($on->copy()->startOfDay())) {
            return false;
        }

        return $this->expires_at->greaterThanOrEqualTo($on->copy()->startOfDay());
    }

    /**
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * @return BelongsTo<Insurer, $this>
     */
    public function insurer(): BelongsTo
    {
        return $this->belongsTo(Insurer::class);
    }
}

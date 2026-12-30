<?php

namespace App\Models\Subscriber;

use App\Enums\Subscriber\ClaimSource;
use App\Enums\Subscriber\ClaimStatus;
use App\Enums\Subscriber\ClaimType;
use App\Models\Shared\Insurer;
use App\Models\User;
use Database\Factories\Subscriber\ClaimFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable([
    'uuid',
    'subscriber_id',
    'branch_id',
    'customer_id',
    'insurer_id',
    'invoice_id',
    'prescription_id',
    'preauth_id',
    'number',
    'type',
    'status',
    'source',
    'amount',
    'approved_amount',
    'gateway_ref',
    'rejection_reason',
    'response',
    'eligibility_snapshot',
    'submitted_at',
    'decided_at',
    'paid_at',
    'paid_reference',
    'created_by',
])]
class Claim extends Model
{
    /** @use HasFactory<ClaimFactory> */
    use HasFactory;

    protected static function newFactory(): ClaimFactory
    {
        return ClaimFactory::new();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => ClaimType::class,
            'status' => ClaimStatus::class,
            'source' => ClaimSource::class,
            'amount' => 'integer',
            'approved_amount' => 'integer',
            'response' => 'array',
            'eligibility_snapshot' => 'array',
            'submitted_at' => 'datetime',
            'decided_at' => 'datetime',
            'paid_at' => 'datetime',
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
     * @return BelongsTo<Branch, $this>
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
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

    /**
     * @return BelongsTo<Invoice, $this>
     */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    /**
     * @return BelongsTo<Prescription, $this>
     */
    public function prescription(): BelongsTo
    {
        return $this->belongsTo(Prescription::class);
    }

    /**
     * @return BelongsTo<Claim, $this>
     */
    public function preauth(): BelongsTo
    {
        return $this->belongsTo(self::class, 'preauth_id');
    }

    /**
     * The claim that consumed this prior approval. One approval covers one invoice.
     *
     * @return HasOne<Claim, $this>
     */
    public function usedByClaim(): HasOne
    {
        return $this->hasOne(self::class, 'preauth_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}

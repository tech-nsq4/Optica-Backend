<?php

namespace App\Models\Subscriber;

use App\Enums\Subscriber\FrameSource;
use App\Enums\Subscriber\OrderStage;
use App\Models\User;
use Database\Factories\Subscriber\OrderFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'subscriber_id',
    'branch_id',
    'customer_id',
    'invoice_id',
    'lab_id',
    'prescription_id',
    'number',
    'lab_ref',
    'prescription_snapshot',
    'seg_height',
    'lens_type_id',
    'lens_type',
    'coatings',
    'tint',
    'pd_right',
    'pd_left',
    'seg_height_right',
    'seg_height_left',
    'frame_source',
    'lab_note',
    'stage',
    'due_at',
    'total',
    'deposit',
    'insurance_share',
    'notified_at',
    'delivered_at',
    'cashier_id',
])]
class Order extends Model
{
    /** @use HasFactory<OrderFactory> */
    use HasFactory;

    protected static function newFactory(): OrderFactory
    {
        return OrderFactory::new();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'prescription_snapshot' => 'array',
            'coatings' => 'array',
            'pd_right' => 'decimal:1',
            'pd_left' => 'decimal:1',
            'seg_height_right' => 'decimal:1',
            'seg_height_left' => 'decimal:1',
            'frame_source' => FrameSource::class,
            'stage' => OrderStage::class,
            'due_at' => 'date',
            'total' => 'integer',
            'deposit' => 'integer',
            'insurance_share' => 'integer',
            'notified_at' => 'datetime',
            'delivered_at' => 'datetime',
        ];
    }

    public function balanceDue(): int
    {
        return max(0, (int) $this->total - (int) $this->deposit - (int) $this->insurance_share);
    }

    public function isLate(): bool
    {
        if ($this->due_at === null || ! $this->stage->isBeforeReady()) {
            return false;
        }

        return $this->due_at->lt(now()->startOfDay());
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
     * @return BelongsTo<Invoice, $this>
     */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    /**
     * @return BelongsTo<Lab, $this>
     */
    public function lab(): BelongsTo
    {
        return $this->belongsTo(Lab::class);
    }

    /**
     * @return BelongsTo<LensOption, $this>
     */
    public function lensType(): BelongsTo
    {
        return $this->belongsTo(LensOption::class, 'lens_type_id');
    }

    /**
     * @return BelongsTo<Prescription, $this>
     */
    public function prescription(): BelongsTo
    {
        return $this->belongsTo(Prescription::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function cashier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cashier_id');
    }

    /**
     * @return HasMany<OrderItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class)->orderBy('sort');
    }

    /**
     * @return HasMany<OrderEvent, $this>
     */
    public function events(): HasMany
    {
        return $this->hasMany(OrderEvent::class)->orderByDesc('id');
    }
}

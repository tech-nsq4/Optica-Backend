<?php

namespace App\Models\Subscriber;

use App\Enums\Subscriber\ExamFollowUpCloseReason;
use App\Enums\Subscriber\ExamFollowUpStatus;
use App\Models\User;
use Database\Factories\Subscriber\ExamFollowUpFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'subscriber_id',
    'branch_id',
    'prescription_id',
    'customer_id',
    'status',
    'reason',
    'note',
    'invoice_id',
    'sale_hold_id',
    'closed_by',
    'closed_at',
])]
class ExamFollowUp extends Model
{
    /** @use HasFactory<ExamFollowUpFactory> */
    use HasFactory;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => 'open',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => ExamFollowUpStatus::class,
            'reason' => ExamFollowUpCloseReason::class,
            'closed_at' => 'datetime',
        ];
    }

    protected static function newFactory(): ExamFollowUpFactory
    {
        return ExamFollowUpFactory::new();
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
     * @return BelongsTo<Prescription, $this>
     */
    public function prescription(): BelongsTo
    {
        return $this->belongsTo(Prescription::class);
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
     * @return BelongsTo<SaleHold, $this>
     */
    public function saleHold(): BelongsTo
    {
        return $this->belongsTo(SaleHold::class, 'sale_hold_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function closedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }
}

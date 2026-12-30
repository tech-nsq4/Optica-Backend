<?php

namespace App\Models\Subscriber;

use App\Enums\Subscriber\TreasuryAccount;
use App\Models\User;
use App\Support\BusinessTime;
use Database\Factories\Subscriber\PayrollRunFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'subscriber_id',
    'branch_id',
    'month',
    'period_from',
    'period_to',
    'commission_through',
    'total_salary',
    'total_commission',
    'total_deduction',
    'total_net',
    'created_by',
    'paid_at',
    'payment_account',
    'payment_reference',
    'paid_by',
    'cancelled_at',
    'cancelled_by',
    'cancel_reason',
])]
class PayrollRun extends Model
{
    /** @use HasFactory<PayrollRunFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'period_from' => 'date',
            'period_to' => 'date',
            'commission_through' => 'datetime',
            'total_salary' => 'integer',
            'total_commission' => 'integer',
            'total_deduction' => 'integer',
            'total_net' => 'integer',
            'paid_at' => 'date',
            'payment_account' => TreasuryAccount::class,
            'cancelled_at' => 'datetime',
        ];
    }

    protected static function newFactory(): PayrollRunFactory
    {
        return PayrollRunFactory::new();
    }

    public function status(): string
    {
        return match (true) {
            $this->cancelled_at !== null => 'cancelled',
            $this->paid_at !== null => 'paid',
            default => 'accrued',
        };
    }

    /**
     * Date of the accrual entry: the recording day when recorded before month end, otherwise the month end.
     */
    public function accrualDate(): string
    {
        return $this->commission_through !== null
            ? $this->commission_through->copy()->timezone(BusinessTime::TIMEZONE)->toDateString()
            : $this->period_to->toDateString();
    }

    /**
     * @return BelongsTo<Branch, $this>
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class)->withTrashed();
    }

    /**
     * @return HasMany<PayrollLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(PayrollLine::class)->orderBy('id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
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

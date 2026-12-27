<?php

namespace App\Models\Subscriber;

use App\Enums\Subscriber\TreasuryAccount;
use App\Models\User;
use Database\Factories\Subscriber\EmployeeAdvanceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'subscriber_id',
    'branch_id',
    'user_id',
    'advance_date',
    'amount',
    'account',
    'notes',
    'created_by',
    'voided_at',
    'void_reason',
    'voided_by',
])]
class EmployeeAdvance extends Model
{
    /** @use HasFactory<EmployeeAdvanceFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'advance_date' => 'date',
            'amount' => 'integer',
            'account' => TreasuryAccount::class,
            'voided_at' => 'datetime',
        ];
    }

    protected static function newFactory(): EmployeeAdvanceFactory
    {
        return EmployeeAdvanceFactory::new();
    }

    public function isVoided(): bool
    {
        return $this->voided_at !== null;
    }

    /**
     * @return BelongsTo<Branch, $this>
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class)->withTrashed();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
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
    public function voider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'voided_by');
    }
}

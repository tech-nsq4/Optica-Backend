<?php

namespace App\Models\Subscriber;

use App\Models\User;
use Database\Factories\Subscriber\PayrollLineFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'payroll_run_id',
    'user_id',
    'salary',
    'commission',
    'advance_deduction',
    'net',
])]
class PayrollLine extends Model
{
    /** @use HasFactory<PayrollLineFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'salary' => 'integer',
            'commission' => 'integer',
            'advance_deduction' => 'integer',
            'net' => 'integer',
        ];
    }

    protected static function newFactory(): PayrollLineFactory
    {
        return PayrollLineFactory::new();
    }

    /**
     * @return BelongsTo<PayrollRun, $this>
     */
    public function run(): BelongsTo
    {
        return $this->belongsTo(PayrollRun::class, 'payroll_run_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}

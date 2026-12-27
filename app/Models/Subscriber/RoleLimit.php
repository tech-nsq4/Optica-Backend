<?php

namespace App\Models\Subscriber;

use Database\Factories\Subscriber\RoleLimitFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'role_id',
    'max_discount_pct',
    'max_return_amount',
    'invoice_days',
])]
class RoleLimit extends Model
{
    /** @use HasFactory<RoleLimitFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'max_discount_pct' => 'integer',
            'max_return_amount' => 'integer',
            'invoice_days' => 'integer',
        ];
    }

    protected static function newFactory(): RoleLimitFactory
    {
        return RoleLimitFactory::new();
    }

    /**
     * @return BelongsTo<Role, $this>
     */
    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }
}

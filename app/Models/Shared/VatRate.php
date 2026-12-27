<?php

namespace App\Models\Shared;

use App\Models\Admin\Admin;
use Database\Factories\Shared\VatRateFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'rate',
    'effective_from',
    'created_by_admin_id',
])]
class VatRate extends Model
{
    /** @use HasFactory<VatRateFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'rate' => 'decimal:2',
            'effective_from' => 'date',
        ];
    }

    protected static function newFactory(): VatRateFactory
    {
        return VatRateFactory::new();
    }

    /**
     * @return BelongsTo<Admin, $this>
     */
    public function createdByAdmin(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'created_by_admin_id');
    }

    /**
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopeEffectiveOn(Builder $query, mixed $date = null): Builder
    {
        $on = $date ?? now()->toDateString();

        return $query
            ->whereDate('effective_from', '<=', $on)
            ->orderByDesc('effective_from')
            ->orderByDesc('id');
    }
}

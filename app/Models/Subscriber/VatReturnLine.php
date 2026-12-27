<?php

namespace App\Models\Subscriber;

use Database\Factories\Subscriber\VatReturnLineFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'vat_return_id',
    'branch_id',
    'output_vat',
    'input_vat',
    'net_vat',
])]
class VatReturnLine extends Model
{
    /** @use HasFactory<VatReturnLineFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'output_vat' => 'integer',
            'input_vat' => 'integer',
            'net_vat' => 'integer',
        ];
    }

    protected static function newFactory(): VatReturnLineFactory
    {
        return VatReturnLineFactory::new();
    }

    /**
     * @return BelongsTo<VatReturn, $this>
     */
    public function vatReturn(): BelongsTo
    {
        return $this->belongsTo(VatReturn::class);
    }

    /**
     * @return BelongsTo<Branch, $this>
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class)->withTrashed();
    }
}

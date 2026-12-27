<?php

namespace App\Models\Subscriber;

use App\Enums\Subscriber\LensOptionKind;
use Database\Factories\Subscriber\LensOptionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'subscriber_id',
    'kind',
    'name',
    'is_active',
    'sort',
])]
class LensOption extends Model
{
    /** @use HasFactory<LensOptionFactory> */
    use HasFactory;

    protected static function newFactory(): LensOptionFactory
    {
        return LensOptionFactory::new();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => LensOptionKind::class,
            'is_active' => 'boolean',
            'sort' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Subscriber, $this>
     */
    public function subscriber(): BelongsTo
    {
        return $this->belongsTo(Subscriber::class);
    }
}

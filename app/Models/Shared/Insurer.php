<?php

namespace App\Models\Shared;

use Database\Factories\Shared\InsurerFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable([
    'name',
    'name_ar',
    'nphies_payer_id',
    'payer_license',
    'is_active',
    'sort',
])]
class Insurer extends Model
{
    /** @use HasFactory<InsurerFactory> */
    use HasFactory, SoftDeletes;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'sort' => 'integer',
        ];
    }

    protected static function newFactory(): InsurerFactory
    {
        return InsurerFactory::new();
    }
}

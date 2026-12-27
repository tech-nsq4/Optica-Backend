<?php

namespace App\Models\Admin;

use App\Enums\Admin\HealthCheckStatus;
use Database\Factories\Admin\PlatformHealthIncidentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

#[Fillable([
    'occurred_on',
    'severity',
    'title',
    'detail',
])]
class PlatformHealthIncident extends Model
{
    /** @use HasFactory<PlatformHealthIncidentFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'occurred_on' => 'date',
            'severity' => HealthCheckStatus::class,
        ];
    }

    protected static function newFactory(): PlatformHealthIncidentFactory
    {
        return PlatformHealthIncidentFactory::new();
    }
}

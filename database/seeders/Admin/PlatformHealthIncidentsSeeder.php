<?php

namespace Database\Seeders\Admin;

use App\Enums\Admin\HealthCheckStatus;
use App\Models\Admin\PlatformHealthIncident;
use Illuminate\Database\Seeder;

class PlatformHealthIncidentsSeeder extends Seeder
{
    public function run(): void
    {
        $incidents = [
            [
                'occurred_on' => '2025-10-20',
                'severity' => HealthCheckStatus::Danger,
                'title' => 'ZATCA gateway slow for 35 minutes (authority side)',
                'detail' => 'No invoices lost: queue retried automatically. Compensation credit added for two shops.',
            ],
            [
                'occurred_on' => '2025-10-12',
                'severity' => HealthCheckStatus::Warn,
                'title' => 'Server downtime for 2 hours due to UpCloud balance exhaustion',
                'detail' => 'Action: enabled auto top-up and alerts when balance is below one month.',
            ],
        ];

        foreach ($incidents as $incident) {
            PlatformHealthIncident::query()->updateOrCreate(
                [
                    'occurred_on' => $incident['occurred_on'],
                    'title' => $incident['title'],
                ],
                $incident,
            );
        }
    }
}

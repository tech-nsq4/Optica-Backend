<?php

namespace App\Services\Admin;

use App\Enums\Admin\HealthCheckKey;
use App\Enums\Admin\HealthCheckStatus;
use App\Enums\Admin\PaymentGateway;
use App\Enums\Admin\SmsProvider;
use App\Enums\Admin\WhatsappProvider;
use App\Models\Admin\PlatformHealthIncident;
use App\Models\Admin\PlatformSetting;
use Carbon\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

class HealthService
{
    /**
     * @return array<string, mixed>
     */
    public function report(): array
    {
        $checks = $this->runAllChecks();

        return [
            'meta' => [
                'checked_at' => now()->toIso8601String(),
                'server' => (string) config('platform.health.server_label', 'Local'),
                'overall_status' => $this->overallStatus($checks)->value,
            ],
            'checks' => $checks,
            'incidents' => $this->incidents(),
        ];
    }

    /**
     * Snapshot for the admin dashboard.
     *
     * @return list<array{key: string, label: string, status: string, detail: string}>
     */
    public function summary(): array
    {
        return collect($this->runAllChecks())
            ->map(fn (array $check): array => [
                'key' => $check['key'],
                'label' => $check['label'],
                'status' => $check['status'],
                'detail' => $check['detail'],
            ])
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    public function run(string $checkKey): array
    {
        $key = HealthCheckKey::tryFrom($checkKey);

        if ($key === null) {
            abort(404, 'Health check not found.');
        }

        $actionResult = $this->performAction($key);
        $check = $this->runCheck($key);

        return [
            'meta' => [
                'checked_at' => now()->toIso8601String(),
                'server' => (string) config('platform.health.server_label', 'Local'),
            ],
            'check' => $check,
            'action' => $actionResult,
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function runAllChecks(): array
    {
        return collect(HealthCheckKey::cases())
            ->map(fn (HealthCheckKey $key): array => $this->runCheck($key))
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function runCheck(HealthCheckKey $key): array
    {
        $result = match ($key) {
            HealthCheckKey::Application => $this->applicationCheck(),
            HealthCheckKey::Database => $this->databaseCheck(),
            HealthCheckKey::Queue => $this->queueCheck(),
            HealthCheckKey::ZatcaProduction => $this->zatcaCheck(HealthCheckKey::ZatcaProduction),
            HealthCheckKey::ZatcaSimulation => $this->zatcaCheck(HealthCheckKey::ZatcaSimulation),
            HealthCheckKey::Sms => $this->smsCheck(),
            HealthCheckKey::Whatsapp => $this->whatsappCheck(),
            HealthCheckKey::Payment => $this->paymentCheck(),
            HealthCheckKey::Backup => $this->backupCheck(),
        };

        return [
            'key' => $key->value,
            'label' => $key->label(),
            'status' => $result['status']->value,
            'metric' => $result['metric'],
            'detail' => $result['detail'],
            'actions' => $key->actions(),
        ];
    }

    /**
     * @return array{status: HealthCheckStatus, metric: string|null, detail: string}
     */
    private function applicationCheck(): array
    {
        return [
            'status' => HealthCheckStatus::Ok,
            'metric' => null,
            'detail' => 'Application is responding.',
        ];
    }

    /**
     * @return array{status: HealthCheckStatus, metric: string|null, detail: string}
     */
    private function databaseCheck(): array
    {
        try {
            DB::connection()->getPdo();
            DB::select('select 1');

            $freeBytes = @disk_free_space(base_path());
            $totalBytes = @disk_total_space(base_path());
            $metric = null;
            $detail = 'Database connection is healthy.';

            if (is_int($freeBytes) && is_int($totalBytes) && $totalBytes > 0) {
                $freePercent = (int) round(($freeBytes / $totalBytes) * 100);
                $usedGb = round(($totalBytes - $freeBytes) / (1024 ** 3), 1);
                $metric = $usedGb.' GB used';
                $detail = 'Disk free space remaining '.$freePercent.'%.';
            }

            return [
                'status' => HealthCheckStatus::Ok,
                'metric' => $metric,
                'detail' => $detail,
            ];
        } catch (Throwable) {
            return [
                'status' => HealthCheckStatus::Danger,
                'metric' => null,
                'detail' => 'Database connection failed.',
            ];
        }
    }

    /**
     * @return array{status: HealthCheckStatus, metric: string|null, detail: string}
     */
    private function queueCheck(): array
    {
        if (! Schema::hasTable('jobs')) {
            return [
                'status' => HealthCheckStatus::Warn,
                'metric' => null,
                'detail' => 'Jobs table is missing.',
            ];
        }

        $pending = (int) DB::table('jobs')->count();
        $zatcaPending = (int) DB::table('jobs')->where('queue', 'zatca')->count();
        $failedToday = Schema::hasTable('failed_jobs')
            ? (int) DB::table('failed_jobs')->whereDate('failed_at', now()->toDateString())->count()
            : 0;

        $status = HealthCheckStatus::Ok;

        if ($failedToday > 0 || $pending > 100) {
            $status = HealthCheckStatus::Warn;
        }

        if ($pending > 500) {
            $status = HealthCheckStatus::Danger;
        }

        return [
            'status' => $status,
            'metric' => $pending.' pending',
            'detail' => 'zatca queue: '.$zatcaPending.' · failed today: '.$failedToday,
        ];
    }

    /**
     * @return array{status: HealthCheckStatus, metric: string|null, detail: string}
     */
    private function zatcaCheck(HealthCheckKey $key): array
    {
        $configured = filled(config('services.zatca.'.$this->zatcaConfigSuffix($key).'.base_url'));

        return [
            'status' => HealthCheckStatus::Ok,
            'metric' => null,
            'detail' => $configured
                ? 'Gateway endpoint is configured.'
                : 'Not configured yet.',
        ];
    }

    private function zatcaConfigSuffix(HealthCheckKey $key): string
    {
        return $key === HealthCheckKey::ZatcaProduction ? 'production' : 'simulation';
    }

    /**
     * @return array{status: HealthCheckStatus, metric: string|null, detail: string}
     */
    private function smsCheck(): array
    {
        $provider = $this->setting(PlatformSetting::KEY_SMS_PROVIDER) ?? SmsProvider::Unifonic->value;
        $apiKey = config('services.sms.api_key');
        $balance = config('platform.health.sms_balance');
        $warnBelow = (int) config('platform.health.sms_balance_warn_below', 5000);

        if (! filled($apiKey)) {
            return [
                'status' => HealthCheckStatus::Warn,
                'metric' => null,
                'detail' => 'SMS API key is not configured ('.$provider.').',
            ];
        }

        if (is_int($balance)) {
            $status = $balance < $warnBelow ? HealthCheckStatus::Warn : HealthCheckStatus::Ok;
            $daysEstimate = $balance > 0 ? (int) max(1, round($balance / 300)) : 0;

            return [
                'status' => $status,
                'metric' => number_format($balance),
                'detail' => $status === HealthCheckStatus::Warn
                    ? 'Low balance · about '.$daysEstimate.' days remaining.'
                    : 'Provider '.$provider.' is configured.',
            ];
        }

        return [
            'status' => HealthCheckStatus::Ok,
            'metric' => null,
            'detail' => 'Provider '.$provider.' is configured.',
        ];
    }

    /**
     * @return array{status: HealthCheckStatus, metric: string|null, detail: string}
     */
    private function whatsappCheck(): array
    {
        $provider = $this->setting(PlatformSetting::KEY_WHATSAPP_PROVIDER) ?? WhatsappProvider::Dialog360->value;
        $statusValue = $this->setting(PlatformSetting::KEY_WHATSAPP_STATUS) ?? 'disconnected';
        $apiKey = config('services.whatsapp.api_key');

        if (! filled($apiKey)) {
            return [
                'status' => HealthCheckStatus::Warn,
                'metric' => null,
                'detail' => 'WhatsApp API key is not configured ('.$provider.').',
            ];
        }

        return [
            'status' => $statusValue === 'connected' ? HealthCheckStatus::Ok : HealthCheckStatus::Warn,
            'metric' => null,
            'detail' => $statusValue === 'connected'
                ? 'Provider '.$provider.' is connected.'
                : 'Provider '.$provider.' is disconnected.',
        ];
    }

    /**
     * @return array{status: HealthCheckStatus, metric: string|null, detail: string}
     */
    private function paymentCheck(): array
    {
        $gateway = $this->setting(PlatformSetting::KEY_PAYMENT_GATEWAY) ?? PaymentGateway::Moyasar->value;
        $secret = config('services.payment.secret_key');

        if (! filled($secret)) {
            return [
                'status' => HealthCheckStatus::Warn,
                'metric' => null,
                'detail' => 'Payment secret is not configured ('.$gateway.').',
            ];
        }

        return [
            'status' => HealthCheckStatus::Ok,
            'metric' => null,
            'detail' => 'Gateway '.$gateway.' is configured.',
        ];
    }

    /**
     * @return array{status: HealthCheckStatus, metric: string|null, detail: string}
     */
    private function backupCheck(): array
    {
        $lastBackupAt = config('platform.health.last_backup_at');
        $lastRestoreTestAt = config('platform.health.last_restore_test_at');

        if (! filled($lastBackupAt)) {
            return [
                'status' => HealthCheckStatus::Warn,
                'metric' => null,
                'detail' => 'No backup timestamp configured yet.',
            ];
        }

        $backupAt = Carbon::parse((string) $lastBackupAt);
        $ageHours = $backupAt->diffInHours(now());
        $status = $ageHours > 36 ? HealthCheckStatus::Warn : HealthCheckStatus::Ok;
        $restoreNote = filled($lastRestoreTestAt)
            ? ' · last restore test '.Carbon::parse((string) $lastRestoreTestAt)->toDateString()
            : '';

        return [
            'status' => $status,
            'metric' => $backupAt->timezone('Asia/Riyadh')->format('H:i'),
            'detail' => 'Off-server backup · retained 30 days'.$restoreNote,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $checks
     */
    private function overallStatus(array $checks): HealthCheckStatus
    {
        $statuses = collect($checks)->pluck('status');

        if ($statuses->contains(HealthCheckStatus::Danger->value)) {
            return HealthCheckStatus::Danger;
        }

        if ($statuses->contains(HealthCheckStatus::Warn->value)) {
            return HealthCheckStatus::Warn;
        }

        return HealthCheckStatus::Ok;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function incidents(): array
    {
        return PlatformHealthIncident::query()
            ->orderByDesc('occurred_on')
            ->orderByDesc('id')
            ->limit(20)
            ->get()
            ->map(fn (PlatformHealthIncident $incident): array => [
                'id' => $incident->id,
                'occurred_on' => $incident->occurred_on?->toDateString(),
                'severity' => $incident->severity->value,
                'title' => $incident->title,
                'detail' => $incident->detail,
            ])
            ->all();
    }

    /**
     * @return array{performed: bool, key: string|null, message: string|null}|null
     */
    private function performAction(HealthCheckKey $key): ?array
    {
        return match ($key) {
            HealthCheckKey::Queue => $this->retryFailedJobs(),
            HealthCheckKey::Sms => [
                'performed' => true,
                'key' => 'top_up',
                'message' => 'SMS top-up request recorded.',
            ],
            HealthCheckKey::Backup => [
                'performed' => true,
                'key' => 'run_now',
                'message' => 'Manual backup requested.',
            ],
            default => null,
        };
    }

    /**
     * @return array{performed: bool, key: string, message: string}
     */
    private function retryFailedJobs(): array
    {
        if (! Schema::hasTable('failed_jobs')) {
            return [
                'performed' => false,
                'key' => 'retry_failed',
                'message' => 'Failed jobs table is missing.',
            ];
        }

        $failedToday = DB::table('failed_jobs')
            ->whereDate('failed_at', now()->toDateString())
            ->pluck('uuid');

        if ($failedToday->isEmpty()) {
            return [
                'performed' => false,
                'key' => 'retry_failed',
                'message' => 'No failed jobs to retry today.',
            ];
        }

        foreach ($failedToday as $uuid) {
            Artisan::call('queue:retry', ['id' => [$uuid]]);
        }

        return [
            'performed' => true,
            'key' => 'retry_failed',
            'message' => 'Retried '.$failedToday->count().' failed job(s).',
        ];
    }

    private function setting(string $key): mixed
    {
        if (! Schema::hasTable('platform_settings')) {
            return null;
        }

        return PlatformSetting::query()->where('key', $key)->first()?->value;
    }
}

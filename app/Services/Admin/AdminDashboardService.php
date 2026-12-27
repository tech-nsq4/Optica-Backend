<?php

namespace App\Services\Admin;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class AdminDashboardService
{
    public function __construct(private HealthService $healthService) {}

    /**
     * Build the platform dashboard payload matching admin.html.
     *
     * Subscriber/billing metrics return zeros until those modules exist.
     *
     * @return array<string, mixed>
     */
    public function getDashboard(): array
    {
        return [
            'summary' => $this->summary(),
            'kpis' => $this->kpis(),
            'mrr_series' => $this->mrrSeries(),
            'attention' => $this->attentionItems(),
            'recent_subscribers' => $this->recentSubscribers(),
            'health' => $this->healthService->summary(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function summary(): array
    {
        return [
            'date' => now('Asia/Riyadh')->toDateString(),
            'subscribers_count' => $this->safeCount('subscribers'),
            'branches_count' => $this->safeCount('branches'),
            'users_count' => $this->safeSubscriberUsersCount(),
        ];
    }

    /**
     * Money amounts are integers in halalas.
     *
     * @return array<string, mixed>
     */
    private function kpis(): array
    {
        return [
            'mrr' => [
                'amount' => $this->currentMrr(),
                'currency' => 'SAR',
                'change_percent' => $this->mrrChangePercent(),
                'comparison_label' => null,
            ],
            'paid_subscribers' => [
                'count' => $this->paidSubscribersCount(),
                'trial_count' => $this->trialSubscribersCount(),
            ],
            'subscriber_invoices_this_month' => [
                'count' => 0,
                'zatca_acceptance_percent' => null,
            ],
            'overdue' => [
                'amount' => $this->overdueAmount(),
                'subscribers_count' => $this->overdueSubscribersCount(),
                'oldest_days' => null,
            ],
        ];
    }

    /**
     * @return list<array{month: string, label: string, amount: int}>
     */
    private function mrrSeries(): array
    {
        $series = [];
        $cursor = now('Asia/Riyadh')->startOfMonth()->subMonths(5);

        for ($i = 0; $i < 6; $i++) {
            $month = $cursor->copy()->addMonths($i);
            $series[] = [
                'month' => $month->format('Y-m'),
                'label' => $month->translatedFormat('F'),
                'amount' => $this->mrrForMonth($month),
            ];
        }

        return $series;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function attentionItems(): array
    {
        $items = [];

        if (! Schema::hasTable('subscribers') || ! Schema::hasTable('subscriptions')) {
            return $items;
        }

        $pastDue = DB::table('subscriptions')
            ->join('subscribers', 'subscribers.id', '=', 'subscriptions.subscriber_id')
            ->where('subscriptions.status', 'past_due')
            ->orderByDesc('subscriptions.updated_at')
            ->limit(10)
            ->get([
                'subscribers.id as subscriber_id',
                'subscribers.name as subscriber_name',
                'subscriptions.monthly_amount',
                'subscriptions.updated_at',
            ]);

        foreach ($pastDue as $row) {
            $items[] = [
                'type' => 'payment',
                'level' => 'danger',
                'title' => $row->subscriber_name.': past due',
                'detail' => 'Subscription payment is past due.',
                'amount' => (int) $row->monthly_amount,
                'link' => [
                    'resource' => 'subscribers',
                    'id' => $row->subscriber_id,
                ],
            ];
        }

        $trialEnding = DB::table('subscribers')
            ->where('status', 'trial')
            ->whereNotNull('trial_ends_at')
            ->whereBetween('trial_ends_at', [now(), now()->addDays(7)])
            ->orderBy('trial_ends_at')
            ->limit(10)
            ->get(['id', 'name', 'trial_ends_at']);

        foreach ($trialEnding as $row) {
            $days = Carbon::parse($row->trial_ends_at)->diffInDays(now());
            $items[] = [
                'type' => 'trial',
                'level' => 'warn',
                'title' => $row->name.': trial ending in '.$days.' days',
                'detail' => 'Trial ends at '.Carbon::parse($row->trial_ends_at)->toDateString(),
                'amount' => null,
                'link' => [
                    'resource' => 'subscribers',
                    'id' => $row->id,
                ],
            ];
        }

        return $items;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function recentSubscribers(): array
    {
        if (! Schema::hasTable('subscribers')) {
            return [];
        }

        $rows = DB::table('subscribers')
            ->orderByDesc('created_at')
            ->limit(5)
            ->get([
                'id',
                'name',
                'city',
                'status',
                'trial_ends_at',
                'created_at',
            ]);

        return $rows->map(function ($row): array {
            $branchesCount = Schema::hasTable('branches')
                ? (int) DB::table('branches')->where('subscriber_id', $row->id)->count()
                : 0;

            return [
                'id' => $row->id,
                'name' => $row->name,
                'city' => $row->city,
                'branches_count' => $branchesCount,
                'status' => $row->status,
                'trial_days_remaining' => $row->trial_ends_at
                    ? max(0, Carbon::parse($row->trial_ends_at)->diffInDays(now()))
                    : null,
                'created_at' => Carbon::parse($row->created_at)->toIso8601String(),
            ];
        })->all();
    }

    private function safeCount(string $table): int
    {
        if (! Schema::hasTable($table)) {
            return 0;
        }

        return (int) DB::table($table)->count();
    }

    private function safeSubscriberUsersCount(): int
    {
        if (! Schema::hasTable('users') || ! Schema::hasColumn('users', 'subscriber_id')) {
            return 0;
        }

        return (int) DB::table('users')->whereNotNull('subscriber_id')->count();
    }

    private function currentMrr(): int
    {
        if (! Schema::hasTable('subscriptions')) {
            return 0;
        }

        return (int) DB::table('subscriptions')
            ->whereIn('status', ['active', 'past_due'])
            ->sum('monthly_amount');
    }

    private function mrrChangePercent(): ?float
    {
        return null;
    }

    private function mrrForMonth(Carbon $month): int
    {
        if (! Schema::hasTable('subscriptions')) {
            return 0;
        }

        // Until billing history exists, only current MRR is meaningful for the active month.
        if ($month->isSameMonth(now('Asia/Riyadh'))) {
            return $this->currentMrr();
        }

        return 0;
    }

    private function paidSubscribersCount(): int
    {
        if (! Schema::hasTable('subscribers')) {
            return 0;
        }

        return (int) DB::table('subscribers')->where('status', 'active')->count();
    }

    private function trialSubscribersCount(): int
    {
        if (! Schema::hasTable('subscribers')) {
            return 0;
        }

        return (int) DB::table('subscribers')->where('status', 'trial')->count();
    }

    private function overdueAmount(): int
    {
        if (! Schema::hasTable('subscriptions')) {
            return 0;
        }

        return (int) DB::table('subscriptions')
            ->where('status', 'past_due')
            ->sum('monthly_amount');
    }

    private function overdueSubscribersCount(): int
    {
        if (! Schema::hasTable('subscriptions')) {
            return 0;
        }

        return (int) DB::table('subscriptions')
            ->where('status', 'past_due')
            ->distinct('subscriber_id')
            ->count('subscriber_id');
    }
}

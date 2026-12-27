<?php

namespace App\Services\Subscriber;

use App\Enums\Shared\SubscriberStatus;
use App\Models\Subscriber\Branch;
use App\Models\Subscriber\Subscriber;
use App\Models\User;
use App\Support\BusinessTime;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class SubscriberDashboardService
{
    private const TIMEZONE = 'Asia/Riyadh';

    /**
     * Build the shop dashboard payload matching dashboard.html.
     *
     * Sales / orders / appointments / ZATCA metrics return zeros until those modules exist.
     *
     * @return array<string, mixed>
     */
    public function getDashboard(User $user, ?int $branchId = null): array
    {
        $subscriber = $this->subscriberOrFail($user);
        $branchIds = $this->allowedBranchIds($user, $subscriber, $branchId);
        $now = now(self::TIMEZONE);

        return [
            'greeting' => $this->greeting($user, $subscriber, $branchIds, $branchId, $now),
            'kpis' => $this->kpis($subscriber, $branchIds, $now),
            'sales_series' => $this->salesSeries($subscriber, $branchIds, 14, $now),
            'ready_orders' => $this->readyOrders($subscriber, $branchIds),
            'branches' => $this->branchComparison($subscriber, $user, $now),
            'appointments_today' => $this->appointmentsToday($subscriber, $branchIds, $now),
            'alerts' => $this->alerts($subscriber, $branchIds, $now),
        ];
    }

    /**
     * @return list<array{date: string, total: int}>
     */
    public function getSalesSeries(User $user, int $days, ?int $branchId = null): array
    {
        $subscriber = $this->subscriberOrFail($user);
        $branchIds = $this->allowedBranchIds($user, $subscriber, $branchId);

        return $this->salesSeries($subscriber, $branchIds, $days, now(self::TIMEZONE));
    }

    /**
     * @return array<string, mixed>
     */
    public function notifyReadyOrder(User $user, int $orderId): array
    {
        $subscriber = $this->subscriberOrFail($user);

        if (! Schema::hasTable('orders')) {
            throw new NotFoundHttpException('Order not found.');
        }

        $branchIds = $this->allowedBranchIds($user, $subscriber, null);

        $order = DB::table('orders')
            ->where('id', $orderId)
            ->where('subscriber_id', $subscriber->id)
            ->when($branchIds !== null, fn ($query) => $query->whereIn('branch_id', $branchIds))
            ->first();

        if ($order === null) {
            throw new NotFoundHttpException('Order not found.');
        }

        if (($order->stage ?? null) !== 'ready') {
            throw ValidationException::withMessages([
                'order' => ['Only ready orders can be notified.'],
            ]);
        }

        $notifiedAt = now();

        DB::table('orders')
            ->where('id', $order->id)
            ->update([
                'notified_at' => $notifiedAt,
                'updated_at' => $notifiedAt,
            ]);

        return [
            'id' => (int) $order->id,
            'number' => $order->number ?? null,
            'notified_at' => $notifiedAt->toIso8601String(),
            'channel' => 'whatsapp',
            'template' => 'order_ready',
        ];
    }

    /**
     * @param  list<int>|null  $branchIds
     * @return array<string, mixed>
     */
    private function greeting(User $user, Subscriber $subscriber, ?array $branchIds, ?int $requestedBranchId, Carbon $now): array
    {
        $branch = match (true) {
            $requestedBranchId !== null => Branch::query()->find($requestedBranchId, ['id', 'name']),
            $user->relationLoaded('defaultBranch') => $user->defaultBranch,
            default => $user->defaultBranch()->first(),
        };

        return [
            'date' => $now->toDateString(),
            'date_label' => $now->translatedFormat('l j F Y'),
            'user_name' => $user->name,
            'subscriber_name' => $subscriber->name,
            'branch_name' => $branch?->name,
            'sales_today_count' => $this->salesTodayCount($subscriber->id, $branchIds, $now),
        ];
    }

    /**
     * Money amounts are integers in halalas.
     *
     * @param  list<int>|null  $branchIds
     * @return array<string, mixed>
     */
    private function kpis(Subscriber $subscriber, ?array $branchIds, Carbon $now): array
    {
        $salesToday = $this->salesTotalBetween(
            $subscriber->id,
            $branchIds,
            $now->copy()->startOfDay(),
            $now,
        );

        $salesSameDayLastWeek = $this->salesTotalBetween(
            $subscriber->id,
            $branchIds,
            $now->copy()->subWeek()->startOfDay(),
            $now->copy()->subWeek(),
        );

        $changePercent = null;
        if ($salesSameDayLastWeek > 0) {
            $changePercent = round((($salesToday - $salesSameDayLastWeek) / $salesSameDayLastWeek) * 100, 1);
        }

        $orderCounts = $this->orderCounts($subscriber->id, $branchIds, $now);
        $appointmentCounts = $this->appointmentCounts($subscriber->id, $branchIds, $now);
        $zatca = $this->zatcaCounts($subscriber->id, $branchIds);

        return [
            'sales_today' => [
                'amount' => $salesToday,
                'currency' => 'SAR',
                'change_percent' => $changePercent,
                'comparison_label' => 'same_day_last_week',
                'same_day_last_week_amount' => $salesSameDayLastWeek,
            ],
            'orders' => [
                'open' => $orderCounts['open'],
                'ready' => $orderCounts['ready'],
                'late' => $orderCounts['late'],
            ],
            'appointments_today' => [
                'total' => $appointmentCounts['total'],
                'booked' => $appointmentCounts['booked'],
                'done' => $appointmentCounts['done'],
                'noshow' => $appointmentCounts['noshow'],
            ],
            'zatca' => [
                'pending' => $zatca['pending'],
                'failed' => $zatca['failed'],
            ],
        ];
    }

    /**
     * @param  list<int>|null  $branchIds
     * @return list<array{date: string, total: int}>
     */
    private function salesSeries(Subscriber $subscriber, ?array $branchIds, int $days, Carbon $now): array
    {
        $days = max(1, min(90, $days));
        $series = [];

        for ($i = $days - 1; $i >= 0; $i--) {
            $day = $now->copy()->subDays($i)->startOfDay();
            $end = $day->copy()->endOfDay();

            if ($day->isSameDay($now)) {
                $end = $now->copy();
            }

            $series[] = [
                'date' => $day->toDateString(),
                'total' => $this->salesTotalBetween($subscriber->id, $branchIds, $day, $end),
            ];
        }

        return $series;
    }

    /**
     * @param  list<int>|null  $branchIds
     * @return list<array<string, mixed>>
     */
    private function readyOrders(Subscriber $subscriber, ?array $branchIds): array
    {
        if (! Schema::hasTable('orders')) {
            return [];
        }

        $rows = DB::table('orders')
            ->leftJoin('customers', 'customers.id', '=', 'orders.customer_id')
            ->where('orders.subscriber_id', $subscriber->id)
            ->where('orders.stage', 'ready')
            ->when($branchIds !== null, fn ($query) => $query->whereIn('orders.branch_id', $branchIds))
            ->orderByDesc('orders.updated_at')
            ->limit(10)
            ->get([
                'orders.id',
                'orders.number',
                'orders.total',
                'orders.deposit',
                'orders.insurance_share',
                'orders.notified_at',
                'customers.name as customer_name',
            ]);

        return $rows->map(function ($row): array {
            $remaining = max(
                0,
                (int) ($row->total ?? 0) - (int) ($row->deposit ?? 0) - (int) ($row->insurance_share ?? 0),
            );

            return [
                'id' => (int) $row->id,
                'number' => $row->number ?? null,
                'customer_name' => $row->customer_name ?? null,
                'remaining_amount' => $remaining,
                'notified_at' => isset($row->notified_at) && $row->notified_at !== null
                    ? Carbon::parse($row->notified_at)->toIso8601String()
                    : null,
            ];
        })->all();
    }

    /**
     * @return list<array{id: int, name: string, total_30d: int}>
     */
    private function branchComparison(Subscriber $subscriber, User $user, Carbon $now): array
    {
        $allowed = $this->allowedBranchIds($user, $subscriber, null);

        $branches = Branch::query()
            ->where('subscriber_id', $subscriber->id)
            ->when($allowed !== null, fn ($query) => $query->whereIn('id', $allowed))
            ->where('is_active', true)
            ->orderBy('id')
            ->get(['id', 'name']);

        $from = $now->copy()->subDays(29)->startOfDay();

        return $branches->map(function (Branch $branch) use ($subscriber, $from, $now): array {
            return [
                'id' => $branch->id,
                'name' => $branch->name,
                'total_30d' => $this->salesTotalBetween($subscriber->id, [$branch->id], $from, $now),
            ];
        })->all();
    }

    /**
     * @param  list<int>|null  $branchIds
     * @return list<array<string, mixed>>
     */
    private function appointmentsToday(Subscriber $subscriber, ?array $branchIds, Carbon $now): array
    {
        if (! Schema::hasTable('appointments')) {
            return [];
        }

        $rows = DB::table('appointments')
            ->leftJoin('customers', 'customers.id', '=', 'appointments.customer_id')
            ->leftJoin('users as examiners', 'examiners.id', '=', 'appointments.examiner_id')
            ->where('appointments.subscriber_id', $subscriber->id)
            ->whereDate('appointments.starts_at', $now->toDateString())
            ->where('appointments.status', '!=', 'cancelled')
            ->when($branchIds !== null, fn ($query) => $query->whereIn('appointments.branch_id', $branchIds))
            ->orderBy('appointments.starts_at')
            ->limit(6)
            ->get([
                'appointments.id',
                'appointments.starts_at',
                'appointments.type',
                'appointments.status',
                'customers.name as customer_name',
                'examiners.name as examiner_name',
            ]);

        return $rows->map(function ($row): array {
            return [
                'id' => (int) $row->id,
                'starts_at' => Carbon::parse($row->starts_at)->toIso8601String(),
                'customer_name' => $row->customer_name ?? null,
                'type' => $row->type ?? null,
                'examiner_name' => $row->examiner_name ?? null,
                'status' => $row->status ?? null,
            ];
        })->all();
    }

    /**
     * @param  list<int>|null  $branchIds
     * @return list<array<string, mixed>>
     */
    private function alerts(Subscriber $subscriber, ?array $branchIds, Carbon $now): array
    {
        $items = [];

        if (
            $subscriber->status === SubscriberStatus::Trial
            && $subscriber->trial_ends_at !== null
            && $subscriber->trial_ends_at->between($now, $now->copy()->addDays(7))
        ) {
            $days = max(0, (int) $now->diffInDays($subscriber->trial_ends_at));
            $items[] = [
                'type' => 'trial',
                'level' => 'warn',
                'title' => 'Trial ending in '.$days.' days',
                'detail' => 'Trial ends on '.$subscriber->trial_ends_at->toDateString().'.',
                'link' => [
                    'resource' => 'settings.billing',
                    'id' => null,
                ],
            ];
        }

        if (Schema::hasTable('orders')) {
            $lateCount = (int) DB::table('orders')
                ->where('subscriber_id', $subscriber->id)
                ->whereNotNull('due_at')
                ->where('due_at', '<', $now)
                ->whereNotIn('stage', ['ready', 'delivered', 'cancelled'])
                ->when($branchIds !== null, fn ($query) => $query->whereIn('branch_id', $branchIds))
                ->count();

            if ($lateCount > 0) {
                $items[] = [
                    'type' => 'late_orders',
                    'level' => 'danger',
                    'title' => $lateCount.' late order'.($lateCount === 1 ? '' : 's'),
                    'detail' => 'Orders past due that are not ready or delivered.',
                    'link' => [
                        'resource' => 'orders',
                        'id' => null,
                    ],
                ];
            }
        }

        return $items;
    }

    /**
     * @param  list<int>|null  $branchIds
     */
    private function salesTotalBetween(int $subscriberId, ?array $branchIds, Carbon $from, Carbon $to): int
    {
        if (! Schema::hasTable('invoices')) {
            return 0;
        }

        $sales = (int) DB::table('invoices')
            ->where('subscriber_id', $subscriberId)
            ->where('type', 'sale')
            ->whereBetween('issued_at', BusinessTime::between($from, $to))
            ->when($branchIds !== null, fn ($query) => $query->whereIn('branch_id', $branchIds))
            ->sum('total');

        $credits = (int) DB::table('invoices')
            ->where('subscriber_id', $subscriberId)
            ->where('type', 'credit')
            ->whereBetween('issued_at', BusinessTime::between($from, $to))
            ->when($branchIds !== null, fn ($query) => $query->whereIn('branch_id', $branchIds))
            ->sum('total');

        return max(0, $sales - $credits);
    }

    /**
     * @param  list<int>|null  $branchIds
     */
    private function salesTodayCount(int $subscriberId, ?array $branchIds, Carbon $now): int
    {
        if (! Schema::hasTable('invoices')) {
            return 0;
        }

        return (int) DB::table('invoices')
            ->where('subscriber_id', $subscriberId)
            ->where('type', 'sale')
            ->whereBetween('issued_at', BusinessTime::between($now->copy()->startOfDay(), $now))
            ->when($branchIds !== null, fn ($query) => $query->whereIn('branch_id', $branchIds))
            ->count();
    }

    /**
     * @param  list<int>|null  $branchIds
     * @return array{open: int, ready: int, late: int}
     */
    private function orderCounts(int $subscriberId, ?array $branchIds, Carbon $now): array
    {
        if (! Schema::hasTable('orders')) {
            return ['open' => 0, 'ready' => 0, 'late' => 0];
        }

        $open = DB::table('orders')
            ->where('subscriber_id', $subscriberId)
            ->when($branchIds !== null, fn ($query) => $query->whereIn('branch_id', $branchIds))
            ->whereNotIn('stage', ['ready', 'delivered', 'cancelled'])
            ->count();

        $ready = DB::table('orders')
            ->where('subscriber_id', $subscriberId)
            ->when($branchIds !== null, fn ($query) => $query->whereIn('branch_id', $branchIds))
            ->where('stage', 'ready')
            ->count();

        $late = DB::table('orders')
            ->where('subscriber_id', $subscriberId)
            ->when($branchIds !== null, fn ($query) => $query->whereIn('branch_id', $branchIds))
            ->whereNotNull('due_at')
            ->where('due_at', '<', $now)
            ->whereNotIn('stage', ['ready', 'delivered', 'cancelled'])
            ->count();

        return [
            'open' => (int) $open,
            'ready' => (int) $ready,
            'late' => (int) $late,
        ];
    }

    /**
     * @param  list<int>|null  $branchIds
     * @return array{total: int, booked: int, done: int, noshow: int}
     */
    private function appointmentCounts(int $subscriberId, ?array $branchIds, Carbon $now): array
    {
        if (! Schema::hasTable('appointments')) {
            return ['total' => 0, 'booked' => 0, 'done' => 0, 'noshow' => 0];
        }

        $rows = DB::table('appointments')
            ->where('subscriber_id', $subscriberId)
            ->whereDate('starts_at', $now->toDateString())
            ->when($branchIds !== null, fn ($query) => $query->whereIn('branch_id', $branchIds))
            ->selectRaw('status, COUNT(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status');

        $booked = (int) ($rows['booked'] ?? $rows['scheduled'] ?? 0);
        $done = (int) ($rows['done'] ?? $rows['completed'] ?? 0);
        $noshow = (int) ($rows['noshow'] ?? $rows['no_show'] ?? 0);

        return [
            'total' => (int) $rows->sum(),
            'booked' => $booked,
            'done' => $done,
            'noshow' => $noshow,
        ];
    }

    /**
     * @param  list<int>|null  $branchIds
     * @return array{pending: int, failed: int}
     */
    private function zatcaCounts(int $subscriberId, ?array $branchIds): array
    {
        if (! Schema::hasTable('invoices') || ! Schema::hasColumn('invoices', 'zatca_status')) {
            return ['pending' => 0, 'failed' => 0];
        }

        $pending = DB::table('invoices')
            ->where('subscriber_id', $subscriberId)
            ->when($branchIds !== null, fn ($query) => $query->whereIn('branch_id', $branchIds))
            ->whereIn('zatca_status', ['pending', 'queued', 'submitted'])
            ->count();

        $failed = DB::table('invoices')
            ->where('subscriber_id', $subscriberId)
            ->when($branchIds !== null, fn ($query) => $query->whereIn('branch_id', $branchIds))
            ->whereIn('zatca_status', ['failed', 'rejected'])
            ->count();

        return [
            'pending' => (int) $pending,
            'failed' => (int) $failed,
        ];
    }

    private function subscriberOrFail(User $user): Subscriber
    {
        $subscriber = $user->subscriber;

        if ($subscriber === null) {
            throw ValidationException::withMessages([
                'subscriber' => ['Subscriber context is missing.'],
            ]);
        }

        return $subscriber;
    }

    /**
     * null = all branches for this subscriber; list = restricted set.
     *
     * @return list<int>|null
     */
    private function allowedBranchIds(User $user, Subscriber $subscriber, ?int $requestedBranchId): ?array
    {
        $allowed = $user->visibleBranchIds();

        if ($requestedBranchId === null) {
            return $allowed;
        }

        $belongs = Branch::query()
            ->where('subscriber_id', $subscriber->id)
            ->where('id', $requestedBranchId)
            ->exists();

        if (! $belongs) {
            throw ValidationException::withMessages([
                'branch' => ['The selected branch is invalid.'],
            ]);
        }

        if ($allowed !== null && ! in_array($requestedBranchId, $allowed, true)) {
            throw ValidationException::withMessages([
                'branch' => ['You do not have access to this branch.'],
            ]);
        }

        return [$requestedBranchId];
    }
}

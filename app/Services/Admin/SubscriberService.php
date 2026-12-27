<?php

namespace App\Services\Admin;

use App\Actions\Admin\AddSubscriberCreditAction;
use App\Actions\Admin\ChangeSubscriberPlanAction;
use App\Actions\Admin\ChangeSubscriberStatusAction;
use App\Actions\Admin\CreateSubscriberAction;
use App\Actions\Admin\DeleteSubscriberAction;
use App\Actions\Admin\ImpersonateSubscriberAction;
use App\Actions\Admin\ResetSubscriberOwnerPasswordAction;
use App\Actions\Admin\UpdateSubscriberAction;
use App\Enums\Shared\SubscriberStatus;
use App\Models\Admin\Admin;
use App\Models\Admin\PlatformAuditLog;
use App\Models\Admin\PlatformCredit;
use App\Models\Subscriber\Invoice;
use App\Models\Subscriber\NotificationLog;
use App\Models\Subscriber\Subscriber;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SubscriberService
{
    public function __construct(
        private CreateSubscriberAction $createSubscriberAction,
        private UpdateSubscriberAction $updateSubscriberAction,
        private ChangeSubscriberStatusAction $changeSubscriberStatusAction,
        private DeleteSubscriberAction $deleteSubscriberAction,
        private ChangeSubscriberPlanAction $changeSubscriberPlanAction,
        private ImpersonateSubscriberAction $impersonateSubscriberAction,
        private ResetSubscriberOwnerPasswordAction $resetSubscriberOwnerPasswordAction,
        private AddSubscriberCreditAction $addSubscriberCreditAction,
    ) {}

    /**
     * @param  array{q?: string|null, status?: string|null, plan?: string|null, per_page?: int|null}  $filters
     * @return LengthAwarePaginator<int, Subscriber>
     */
    public function list(array $filters): LengthAwarePaginator
    {
        $query = Subscriber::query()
            ->with(['subscription.plan', 'branches', 'cityLocation', 'area'])
            ->withCount(['branches'])
            ->latest('id');

        $this->applyFilters($query, $filters);

        $perPage = (int) ($filters['per_page'] ?? 25);

        return $query->paginate(max(1, min($perPage, 100)));
    }

    /**
     * @param  array{q?: string|null, status?: string|null, plan?: string|null}  $filters
     * @return array{all: int, active: int, trial: int, overdue: int, suspended: int}
     */
    public function statusCounts(array $filters): array
    {
        $query = Subscriber::query();
        $this->applySearchAndPlanFilters($query, $filters);

        $counts = (clone $query)
            ->selectRaw('status, COUNT(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status');

        return [
            'all' => (int) $counts->sum(),
            'active' => (int) ($counts[SubscriberStatus::Active->value] ?? 0),
            'trial' => (int) ($counts[SubscriberStatus::Trial->value] ?? 0),
            'overdue' => (int) ($counts[SubscriberStatus::PastDue->value] ?? 0),
            'suspended' => (int) ($counts[SubscriberStatus::Suspended->value] ?? 0),
        ];
    }

    /**
     * @param  array{q?: string|null, status?: string|null, plan?: string|null}  $filters
     */
    public function export(array $filters): StreamedResponse
    {
        $filename = 'opticflow-subscribers-'.now()->format('Ymd-His').'.csv';

        return response()->streamDownload(function () use ($filters): void {
            $out = fopen('php://output', 'w');
            if ($out === false) {
                return;
            }

            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, [
                'id',
                'name',
                'slug',
                'status',
                'owner_name',
                'owner_phone',
                'city',
                'plan',
                'monthly_amount',
                'branches_count',
                'created_at',
            ]);

            $query = Subscriber::query()
                ->with(['subscription.plan'])
                ->withCount('branches')
                ->orderBy('id');

            $this->applyFilters($query, $filters);

            $query->chunkById(200, function (Collection $rows) use ($out): void {
                foreach ($rows as $subscriber) {
                    /** @var Subscriber $subscriber */
                    fputcsv($out, [
                        $subscriber->id,
                        $subscriber->name,
                        $subscriber->slug,
                        $subscriber->status?->value,
                        $subscriber->owner_name,
                        $subscriber->owner_phone,
                        $subscriber->city,
                        $subscriber->subscription?->plan?->slug,
                        $subscriber->subscription?->monthly_amount,
                        $subscriber->branches_count,
                        $subscriber->created_at?->toDateTimeString(),
                    ]);
                }
            });

            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function show(Subscriber $subscriber): Subscriber
    {
        return $subscriber->load(['subscription.plan', 'branches', 'cityLocation', 'area'])->loadCount('branches');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, ?Admin $admin = null): Subscriber
    {
        return $this->createSubscriberAction->handle($data, $admin);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Subscriber $subscriber, array $data): Subscriber
    {
        return $this->updateSubscriberAction->handle($subscriber, $data);
    }

    /**
     * @param  array{status: string, reason?: string|null}  $data
     */
    public function changeStatus(Subscriber $subscriber, array $data): Subscriber
    {
        return $this->changeSubscriberStatusAction->handle($subscriber, $data);
    }

    /**
     * @param  array{plan_id: int, effective?: string|null}  $data
     * @return array{subscriber: Subscriber, effective: string}
     */
    public function changePlan(
        Subscriber $subscriber,
        array $data,
        Admin $admin,
        ?string $ipAddress = null,
        ?string $userAgent = null,
    ): array {
        return $this->changeSubscriberPlanAction->handle($subscriber, $data, $admin, $ipAddress, $userAgent);
    }

    /**
     * @param  array{reason: string, mode?: string|null}  $data
     * @return array<string, mixed>
     */
    public function impersonate(
        Subscriber $subscriber,
        array $data,
        Admin $admin,
        ?string $ipAddress = null,
        ?string $userAgent = null,
    ): array {
        return $this->impersonateSubscriberAction->handle($subscriber, $data, $admin, $ipAddress, $userAgent);
    }

    /**
     * @param  array{verification_note?: string|null}  $data
     * @return array<string, mixed>
     */
    public function ownerReset(
        Subscriber $subscriber,
        array $data,
        Admin $admin,
        ?string $ipAddress = null,
        ?string $userAgent = null,
    ): array {
        return $this->resetSubscriberOwnerPasswordAction->handle($subscriber, $data, $admin, $ipAddress, $userAgent);
    }

    /**
     * @param  array{amount: int, reason?: string|null}  $data
     */
    public function addCredit(
        Subscriber $subscriber,
        array $data,
        Admin $admin,
        ?string $ipAddress = null,
        ?string $userAgent = null,
    ): PlatformCredit {
        return $this->addSubscriberCreditAction->handle($subscriber, $data, $admin, $ipAddress, $userAgent);
    }

    /**
     * @return array<string, mixed>
     */
    public function usage(Subscriber $subscriber): array
    {
        $subscriber->loadMissing('subscription.plan');
        $plan = $subscriber->subscription?->plan;

        $branchesUsed = $subscriber->branches()->count();
        $usersUsed = User::query()->where('subscriber_id', $subscriber->id)->where('is_active', true)->count();

        $monthStart = now()->startOfMonth();
        $smsUsed = NotificationLog::query()
            ->where('subscriber_id', $subscriber->id)
            ->where('status', 'sent')
            ->where('sent_at', '>=', $monthStart)
            ->count();

        $invoicesThisMonth = Invoice::query()
            ->where('subscriber_id', $subscriber->id)
            ->where('issued_at', '>=', $monthStart)
            ->count();

        $shopSalesThisMonth = (int) Invoice::query()
            ->where('subscriber_id', $subscriber->id)
            ->where('issued_at', '>=', $monthStart)
            ->where('type', 'sale')
            ->sum('total');

        return [
            'plan' => $plan === null ? null : [
                'id' => $plan->id,
                'name' => $plan->name,
                'name_ar' => $plan->name_ar,
                'slug' => $plan->slug,
            ],
            'branches' => [
                'used' => $branchesUsed,
                'limit' => $plan?->branch_limit,
            ],
            'users' => [
                'used' => $usersUsed,
                'limit' => $plan?->user_limit,
            ],
            'sms' => [
                'used' => $smsUsed,
                'limit' => $plan?->sms_quota,
            ],
            'storage' => [
                'used_bytes' => 0,
                'limit_bytes' => null,
            ],
            'invoices_this_month' => $invoicesThisMonth,
            'shop_sales_this_month' => $shopSalesThisMonth,
            'credits_balance' => (int) PlatformCredit::query()->where('subscriber_id', $subscriber->id)->sum('amount'),
        ];
    }

    /**
     * @return LengthAwarePaginator<int, PlatformAuditLog>
     */
    public function auditLogs(Subscriber $subscriber, int $perPage = 25): LengthAwarePaginator
    {
        return PlatformAuditLog::query()
            ->with('admin')
            ->where('meta->subscriber_id', $subscriber->id)
            ->orderByDesc('id')
            ->paginate(max(1, min($perPage, 100)));
    }

    public function delete(Subscriber $subscriber): void
    {
        $this->deleteSubscriberAction->handle($subscriber);
    }

    /**
     * @param  array{q?: string|null, status?: string|null, plan?: string|null}  $filters
     * @param  Builder<Subscriber>  $query
     */
    private function applyFilters(Builder $query, array $filters): void
    {
        $this->applySearchAndPlanFilters($query, $filters);

        if (filled($filters['status'] ?? null) && $filters['status'] !== 'all') {
            $status = (string) $filters['status'];

            if ($status === 'overdue') {
                $query->where('status', SubscriberStatus::PastDue);
            } else {
                $query->where('status', $status);
            }
        }
    }

    /**
     * @param  array{q?: string|null, plan?: string|null}  $filters
     * @param  Builder<Subscriber>  $query
     */
    private function applySearchAndPlanFilters(Builder $query, array $filters): void
    {
        if (filled($filters['q'] ?? null)) {
            $q = trim((string) $filters['q']);
            $query->where(function (Builder $builder) use ($q): void {
                $builder
                    ->where('name', 'like', "%{$q}%")
                    ->orWhere('slug', 'like', "%{$q}%")
                    ->orWhere('owner_name', 'like', "%{$q}%")
                    ->orWhere('owner_phone', 'like', "%{$q}%")
                    ->orWhere('city', 'like', "%{$q}%");
            });
        }

        if (filled($filters['plan'] ?? null)) {
            $plan = (string) $filters['plan'];
            $query->whereHas('subscription.plan', function (Builder $builder) use ($plan): void {
                $builder
                    ->where('slug', $plan)
                    ->orWhere('name', $plan)
                    ->orWhere('name_ar', $plan);
            });
        }
    }
}

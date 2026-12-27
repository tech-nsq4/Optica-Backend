<?php

namespace App\Services\Subscriber;

use App\Enums\Subscriber\FixedAssetAcquisition;
use App\Enums\Subscriber\LedgerAccountRole;
use App\Enums\Subscriber\TreasuryAccount;
use App\Models\Subscriber\AccountingPeriodLock;
use App\Models\Subscriber\Branch;
use App\Models\Subscriber\DepreciationLine;
use App\Models\Subscriber\DepreciationRun;
use App\Models\Subscriber\FixedAsset;
use App\Models\Subscriber\Subscriber;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Fixed assets (new purchase or an old owned asset), straight-line monthly depreciation, and disposal or sale.
 */
class FixedAssetService
{
    private const TIMEZONE = 'Asia/Riyadh';

    private const ASSET_RELATIONS = ['branch', 'creator', 'disposer', 'voider'];

    private const RUN_RELATIONS = ['lines.asset', 'lines.branch', 'creator', 'canceller'];

    public function __construct(
        private AutoJournalService $autoJournalService,
        private FiscalYearGuard $fiscalYearGuard,
    ) {}

    /**
     * @param  array{branch_id?: int|null, status?: string|null}  $filters
     * @return array{assets: Collection<int, FixedAsset>, totals: array{cost: int, accumulated_depreciation: int, book_value: int}, depreciated_through: string|null}
     */
    public function index(User $user, array $filters = []): array
    {
        $subscriber = $this->subscriberOrFail($user);
        $branchIds = $this->allowedBranchIds($user, $subscriber, $filters['branch_id'] ?? null);
        $status = $filters['status'] ?? null;

        $assets = $this->withRunDepreciation(FixedAsset::query())
            ->with(self::ASSET_RELATIONS)
            ->where('subscriber_id', $subscriber->id)
            ->when($branchIds !== null, fn ($query) => $query->whereIn('branch_id', $branchIds))
            ->orderByDesc('acquired_at')
            ->orderByDesc('id')
            ->get()
            ->when(filled($status), fn (Collection $items) => $items->filter(fn (FixedAsset $asset): bool => $asset->status() === $status)->values());

        $held = $assets->filter(fn (FixedAsset $asset): bool => ! $asset->isVoided() && ! $asset->isDisposed());

        return [
            'assets' => $assets,
            'totals' => [
                'cost' => (int) $held->sum('cost'),
                'accumulated_depreciation' => (int) $held->sum(fn (FixedAsset $asset): int => $asset->accumulatedDepreciation()),
                'book_value' => (int) $held->sum(fn (FixedAsset $asset): int => $asset->bookValue()),
            ],
            'depreciated_through' => $this->lastRunMonth($subscriber->id),
        ];
    }

    /**
     * @param  array{branch_id: int, name: string, category?: string|null, acquisition_type: string, acquired_at: string, cost: int, vat?: int|null, salvage_value?: int|null, useful_life_months: int, opening_depreciation?: int|null, payment_account?: string|null, reference?: string|null, notes?: string|null}  $data
     */
    public function create(User $user, array $data): FixedAsset
    {
        $subscriber = $this->subscriberOrFail($user);
        $branchId = (int) $data['branch_id'];
        $this->allowedBranchIds($user, $subscriber, $branchId);

        $type = FixedAssetAcquisition::from((string) $data['acquisition_type']);
        $isPurchase = $type === FixedAssetAcquisition::Purchase;
        $cost = (int) $data['cost'];
        $vat = $isPurchase ? (int) ($data['vat'] ?? 0) : 0;
        $salvage = (int) ($data['salvage_value'] ?? 0);
        $opening = $isPurchase ? 0 : (int) ($data['opening_depreciation'] ?? 0);
        $date = $this->parseDate((string) $data['acquired_at']);

        if ($opening > $cost) {
            throw ValidationException::withMessages([
                'opening_depreciation' => ['The prior depreciation cannot exceed the cost.'],
            ]);
        }

        if ($salvage > $cost - $opening) {
            throw ValidationException::withMessages([
                'salvage_value' => ['The salvage value cannot exceed the remaining book value.'],
            ]);
        }

        if ($isPurchase && ! filled($data['payment_account'] ?? null)) {
            throw ValidationException::withMessages([
                'payment_account' => ['Choose whether the asset was paid from the cash box or the bank.'],
            ]);
        }

        $this->assertNotFuture($date, 'acquired_at');
        $this->assertPostable($subscriber->id, $date, 'acquired_at');
        $account = $isPurchase ? TreasuryAccount::from((string) $data['payment_account']) : null;

        $asset = DB::transaction(function () use ($user, $subscriber, $branchId, $type, $isPurchase, $cost, $vat, $salvage, $opening, $date, $account, $data): FixedAsset {
            $asset = FixedAsset::query()->create([
                'subscriber_id' => $subscriber->id,
                'branch_id' => $branchId,
                'name' => trim((string) $data['name']),
                'category' => filled($data['category'] ?? null) ? trim((string) $data['category']) : null,
                'acquisition_type' => $type,
                'acquired_at' => $date,
                'cost' => $cost,
                'vat' => $vat,
                'salvage_value' => $salvage,
                'useful_life_months' => (int) $data['useful_life_months'],
                'opening_depreciation' => $opening,
                'payment_account' => $account,
                'reference' => filled($data['reference'] ?? null) ? trim((string) $data['reference']) : null,
                'notes' => filled($data['notes'] ?? null) ? trim((string) $data['notes']) : null,
                'created_by' => $user->id,
            ]);

            $lines = $isPurchase
                ? [
                    ['account' => LedgerAccountRole::FixedAssets, 'debit' => $cost, 'description' => $asset->name],
                    ['account' => LedgerAccountRole::VatInput, 'debit' => $vat, 'description' => 'ضريبة مدخلات شراء أصل'],
                    ['account' => $account, 'credit' => $cost + $vat, 'description' => 'شراء أصل ثابت'],
                ]
                : [
                    ['account' => LedgerAccountRole::FixedAssets, 'debit' => $cost, 'description' => $asset->name],
                    ['account' => LedgerAccountRole::AccumulatedDepreciation, 'credit' => $opening, 'description' => 'الإهلاك السابق للأصل'],
                    ['account' => LedgerAccountRole::Capital, 'credit' => $cost - $opening, 'description' => 'أصل قديم مملوك من قبل'],
                ];

            $this->autoJournalService->post(
                subscriberId: $subscriber->id,
                branchId: $branchId,
                date: $date,
                sourceType: AutoJournalService::SOURCE_FIXED_ASSET,
                sourceId: (int) $asset->id,
                notes: ($isPurchase ? 'شراء أصل ثابت: ' : 'تسجيل أصل قديم: ').$asset->name,
                lines: $lines,
                userId: $user->id,
            );

            return $asset;
        });

        return $this->fresh($asset);
    }

    public function void(User $user, FixedAsset $asset, string $reason): FixedAsset
    {
        $subscriber = $this->subscriberOrFail($user);
        $this->assertOwnsAsset($subscriber, $asset);
        $this->allowedBranchIds($user, $subscriber, (int) $asset->branch_id);

        if ($asset->isVoided()) {
            throw ValidationException::withMessages([
                'asset' => ['This asset is already voided.'],
            ]);
        }

        if ($asset->isDisposed()) {
            throw ValidationException::withMessages([
                'asset' => ['Cancel the disposal of this asset first.'],
            ]);
        }

        $this->assertPostable($subscriber->id, $asset->acquired_at->toDateString(), 'asset');

        DB::transaction(function () use ($user, $subscriber, $asset, $reason): void {
            Subscriber::query()->whereKey($subscriber->id)->lockForUpdate()->first();

            if ($this->runDepreciation((int) $asset->id) > 0) {
                throw ValidationException::withMessages([
                    'asset' => ['Cancel the depreciation runs of this asset first.'],
                ]);
            }

            $asset->forceFill([
                'voided_at' => now(),
                'void_reason' => trim($reason),
                'voided_by' => $user->id,
            ])->save();

            $this->autoJournalService->reverse($subscriber->id, AutoJournalService::SOURCE_FIXED_ASSET, (int) $asset->id, $user->id, trim($reason));
        });

        return $this->fresh($asset);
    }

    /**
     * @param  array{disposed_at: string, proceeds?: int|null, vat?: int|null, account?: string|null, reason?: string|null}  $data
     */
    public function dispose(User $user, FixedAsset $asset, array $data): FixedAsset
    {
        $subscriber = $this->subscriberOrFail($user);
        $this->assertOwnsAsset($subscriber, $asset);
        $this->allowedBranchIds($user, $subscriber, (int) $asset->branch_id);

        $date = $this->parseDate((string) $data['disposed_at']);
        $proceeds = (int) ($data['proceeds'] ?? 0);
        $vat = (int) ($data['vat'] ?? 0);

        if ($proceeds + $vat > 0 && ! filled($data['account'] ?? null)) {
            throw ValidationException::withMessages([
                'account' => ['Choose whether the sale proceeds went to the cash box or the bank.'],
            ]);
        }

        $account = $proceeds + $vat > 0 ? TreasuryAccount::from((string) $data['account']) : null;

        DB::transaction(function () use ($user, $subscriber, $asset, $date, $proceeds, $vat, $account, $data): void {
            Subscriber::query()->whereKey($subscriber->id)->lockForUpdate()->first();
            $asset = FixedAsset::query()->whereKey($asset->id)->lockForUpdate()->firstOrFail();

            if ($asset->isVoided() || $asset->isDisposed()) {
                throw ValidationException::withMessages([
                    'asset' => ['Only an asset in service can be disposed.'],
                ]);
            }

            if ($date < $asset->acquired_at->toDateString()) {
                throw ValidationException::withMessages([
                    'disposed_at' => ['The disposal date cannot be before the acquisition date.'],
                ]);
            }

            $this->assertNotFuture($date, 'disposed_at');
            $this->assertPostable($subscriber->id, $date, 'disposed_at');

            $disposalMonth = substr($date, 0, 7);
            $lastAssetMonth = DepreciationLine::query()
                ->join('depreciation_runs as dr', 'dr.id', '=', 'depreciation_lines.depreciation_run_id')
                ->where('depreciation_lines.fixed_asset_id', $asset->id)
                ->whereNull('dr.cancelled_at')
                ->max('dr.month');

            if ($lastAssetMonth !== null && $lastAssetMonth >= $disposalMonth) {
                throw ValidationException::withMessages([
                    'disposed_at' => ['Depreciation of this asset is recorded through '.$lastAssetMonth.'; the disposal date must be after that month.'],
                ]);
            }

            $runDepreciation = $this->runDepreciation((int) $asset->id);
            $previousMonth = Carbon::createFromFormat('!Y-m', $disposalMonth, self::TIMEZONE)->subMonthNoOverflow()->format('Y-m');
            if ($this->dueThrough($asset, $previousMonth) > $runDepreciation) {
                throw ValidationException::withMessages([
                    'disposed_at' => ['Record depreciation through '.$previousMonth.' before disposing this asset.'],
                ]);
            }

            $accumulated = (int) $asset->opening_depreciation + $runDepreciation;
            $bookValue = (int) $asset->cost - $accumulated;
            $gain = $proceeds - $bookValue;

            $asset->forceFill([
                'disposed_at' => $date,
                'disposal_proceeds' => $proceeds,
                'disposal_vat' => $vat,
                'disposal_account' => $account,
                'disposal_reason' => filled($data['reason'] ?? null) ? trim((string) $data['reason']) : null,
                'disposed_by' => $user->id,
            ])->save();

            $this->autoJournalService->post(
                subscriberId: $subscriber->id,
                branchId: (int) $asset->branch_id,
                date: $date,
                sourceType: AutoJournalService::SOURCE_FIXED_ASSET_DISPOSAL,
                sourceId: (int) $asset->id,
                notes: ($proceeds > 0 ? 'بيع أصل ثابت: ' : 'استبعاد أصل ثابت: ').$asset->name,
                lines: [
                    ...($account !== null ? [['account' => $account, 'debit' => $proceeds + $vat, 'description' => 'متحصلات بيع الأصل']] : []),
                    ['account' => LedgerAccountRole::AccumulatedDepreciation, 'debit' => $accumulated, 'description' => 'إقفال مجمع إهلاك الأصل'],
                    ['account' => LedgerAccountRole::AssetDisposalLoss, 'debit' => max(0, -$gain), 'description' => 'خسارة استبعاد الأصل'],
                    ['account' => LedgerAccountRole::FixedAssets, 'credit' => (int) $asset->cost, 'description' => $asset->name],
                    ['account' => LedgerAccountRole::VatOutput, 'credit' => $vat, 'description' => 'ضريبة مخرجات بيع أصل'],
                    ['account' => LedgerAccountRole::AssetDisposalGain, 'credit' => max(0, $gain), 'description' => 'ربح بيع الأصل'],
                ],
                userId: $user->id,
            );
        });

        return $this->fresh($asset);
    }

    public function cancelDisposal(User $user, FixedAsset $asset, ?string $reason): FixedAsset
    {
        $subscriber = $this->subscriberOrFail($user);
        $this->assertOwnsAsset($subscriber, $asset);
        $this->allowedBranchIds($user, $subscriber, (int) $asset->branch_id);

        if (! $asset->isDisposed() || $asset->isVoided()) {
            throw ValidationException::withMessages([
                'asset' => ['This asset is not disposed.'],
            ]);
        }

        $this->assertPostable($subscriber->id, $asset->disposed_at->toDateString(), 'asset');
        $reason = filled($reason) ? trim((string) $reason) : null;

        DB::transaction(function () use ($user, $subscriber, $asset, $reason): void {
            $asset->forceFill([
                'disposed_at' => null,
                'disposal_proceeds' => 0,
                'disposal_vat' => 0,
                'disposal_account' => null,
                'disposal_reason' => null,
                'disposed_by' => null,
            ])->save();

            $this->autoJournalService->reverse($subscriber->id, AutoJournalService::SOURCE_FIXED_ASSET_DISPOSAL, (int) $asset->id, $user->id, $reason ?? 'إلغاء استبعاد الأصل');
        });

        return $this->fresh($asset);
    }

    /**
     * @return array{runs: Collection<int, DepreciationRun>, depreciated_through: string|null}
     */
    public function runs(User $user): array
    {
        $subscriber = $this->subscriberOrFail($user);
        $this->assertAllBranches($user);

        return [
            'runs' => DepreciationRun::query()
                ->with(self::RUN_RELATIONS)
                ->where('subscriber_id', $subscriber->id)
                ->orderByDesc('month')
                ->orderByDesc('id')
                ->get(),
            'depreciated_through' => $this->lastRunMonth($subscriber->id),
        ];
    }

    /**
     * @return array{month: string, period_to: string, lines: list<array{fixed_asset_id: int, name: string, branch_id: int, monthly: int, amount: int}>, branches: list<array{branch_id: int, amount: int}>, total: int}
     */
    public function preview(User $user, string $month): array
    {
        $subscriber = $this->subscriberOrFail($user);
        $this->assertAllBranches($user);
        $to = $this->monthEnd($month);
        $this->assertCanRecord($subscriber->id, $month, $to);

        $lines = $this->draftLines($subscriber->id, $month, $to);

        return [
            'month' => $month,
            'period_to' => $to,
            'lines' => $lines,
            'branches' => $this->branchTotals($lines),
            'total' => (int) array_sum(array_column($lines, 'amount')),
        ];
    }

    public function record(User $user, string $month): DepreciationRun
    {
        $subscriber = $this->subscriberOrFail($user);
        $this->assertAllBranches($user);
        $to = $this->monthEnd($month);

        $run = DB::transaction(function () use ($user, $subscriber, $month, $to): DepreciationRun {
            Subscriber::query()->whereKey($subscriber->id)->lockForUpdate()->first();
            $this->assertCanRecord($subscriber->id, $month, $to);

            $lines = $this->draftLines($subscriber->id, $month, $to);
            if ($lines === []) {
                throw ValidationException::withMessages([
                    'month' => ['There is no depreciation due for this month.'],
                ]);
            }

            $run = DepreciationRun::query()->create([
                'subscriber_id' => $subscriber->id,
                'month' => $month,
                'period_to' => $to,
                'total' => (int) array_sum(array_column($lines, 'amount')),
                'created_by' => $user->id,
            ]);

            foreach ($lines as $line) {
                DepreciationLine::query()->create([
                    'depreciation_run_id' => $run->id,
                    'fixed_asset_id' => $line['fixed_asset_id'],
                    'branch_id' => $line['branch_id'],
                    'amount' => $line['amount'],
                ]);
            }

            foreach ($this->branchTotals($lines) as $branch) {
                $this->autoJournalService->post(
                    subscriberId: $subscriber->id,
                    branchId: $branch['branch_id'],
                    date: $to,
                    sourceType: AutoJournalService::SOURCE_DEPRECIATION,
                    sourceId: (int) $run->id,
                    notes: 'إهلاك الأصول الثابتة حتى شهر '.$month,
                    lines: [
                        ['account' => LedgerAccountRole::DepreciationExpense, 'debit' => $branch['amount'], 'description' => 'إهلاك شهر '.$month],
                        ['account' => LedgerAccountRole::AccumulatedDepreciation, 'credit' => $branch['amount'], 'description' => 'مجمع الإهلاك'],
                    ],
                    userId: $user->id,
                );
            }

            return $run;
        });

        return $run->load(self::RUN_RELATIONS);
    }

    public function cancelRun(User $user, DepreciationRun $run, ?string $reason): DepreciationRun
    {
        $subscriber = $this->subscriberOrFail($user);
        $this->assertAllBranches($user);

        if ((int) $run->subscriber_id !== (int) $subscriber->id) {
            abort(404);
        }

        if ($run->isCancelled()) {
            throw ValidationException::withMessages([
                'run' => ['This depreciation run is already cancelled.'],
            ]);
        }

        if ($this->lastRunMonth($subscriber->id) !== $run->month) {
            throw ValidationException::withMessages([
                'run' => ['Only the latest depreciation run can be cancelled.'],
            ]);
        }

        $disposed = FixedAsset::query()
            ->whereIn('id', $run->lines()->pluck('fixed_asset_id'))
            ->whereNotNull('disposed_at')
            ->value('name');

        if ($disposed !== null) {
            throw ValidationException::withMessages([
                'run' => ['Cancel the disposal of '.$disposed.' first.'],
            ]);
        }

        $this->assertPostable($subscriber->id, $run->period_to->toDateString(), 'run');
        $reason = filled($reason) ? trim((string) $reason) : null;

        DB::transaction(function () use ($user, $subscriber, $run, $reason): void {
            $run->forceFill([
                'cancelled_at' => now(),
                'cancelled_by' => $user->id,
                'cancel_reason' => $reason,
            ])->save();

            $this->autoJournalService->reverse($subscriber->id, AutoJournalService::SOURCE_DEPRECIATION, (int) $run->id, $user->id, $reason ?? 'إلغاء إهلاك الأصول');
        });

        return $run->refresh()->load(self::RUN_RELATIONS);
    }

    /**
     * Cost and accumulated depreciation per branch of assets still held, for the auto-journal opening entry.
     *
     * @return array<int, array{cost: int, accumulated: int}>
     */
    public function heldBalances(int $subscriberId): array
    {
        $balances = [];

        $this->withRunDepreciation(FixedAsset::query())
            ->where('subscriber_id', $subscriberId)
            ->whereNull('voided_at')
            ->whereNull('disposed_at')
            ->get()
            ->each(function (FixedAsset $asset) use (&$balances): void {
                $branchId = (int) $asset->branch_id;
                $balances[$branchId] ??= ['cost' => 0, 'accumulated' => 0];
                $balances[$branchId]['cost'] += (int) $asset->cost;
                $balances[$branchId]['accumulated'] += $asset->accumulatedDepreciation();
            });

        return $balances;
    }

    /**
     * Straight-line depreciation due from the acquisition month through the given month; stops the month before disposal.
     */
    private function dueThrough(FixedAsset $asset, string $month): int
    {
        $life = max(1, (int) $asset->useful_life_months);
        $start = $asset->acquired_at->format('Y-m');

        if ($asset->disposed_at !== null) {
            $lastMonth = $asset->disposed_at->copy()->startOfMonth()->subMonthNoOverflow()->format('Y-m');
            $month = min($month, $lastMonth);
        }

        if ($month < $start) {
            return 0;
        }

        [$startYear, $startMonth] = array_map('intval', explode('-', $start));
        [$year, $monthNumber] = array_map('intval', explode('-', $month));
        $elapsed = min($life, ($year - $startYear) * 12 + ($monthNumber - $startMonth) + 1);

        return intdiv($asset->depreciableBase() * $elapsed, $life);
    }

    /**
     * Catch-up depreciation for every asset in service: due through the month minus what runs already recorded.
     *
     * @return list<array{fixed_asset_id: int, name: string, branch_id: int, monthly: int, amount: int}>
     */
    private function draftLines(int $subscriberId, string $month, string $to): array
    {
        $lines = [];

        $this->withRunDepreciation(FixedAsset::query())
            ->where('subscriber_id', $subscriberId)
            ->whereNull('voided_at')
            ->whereDate('acquired_at', '<=', $to)
            ->where(fn ($query) => $query->whereNull('disposed_at')->orWhereDate('disposed_at', '>', $to))
            ->orderBy('branch_id')
            ->orderBy('id')
            ->get()
            ->each(function (FixedAsset $asset) use ($month, &$lines): void {
                $amount = $this->dueThrough($asset, $month) - (int) ($asset->run_depreciation ?? 0);

                if ($amount > 0) {
                    $lines[] = [
                        'fixed_asset_id' => (int) $asset->id,
                        'name' => $asset->name,
                        'branch_id' => (int) $asset->branch_id,
                        'monthly' => intdiv($asset->depreciableBase(), max(1, (int) $asset->useful_life_months)),
                        'amount' => $amount,
                    ];
                }
            });

        return $lines;
    }

    /**
     * @param  list<array{branch_id: int, amount: int}>  $lines
     * @return list<array{branch_id: int, amount: int}>
     */
    private function branchTotals(array $lines): array
    {
        $totals = [];

        foreach ($lines as $line) {
            $totals[$line['branch_id']] = ($totals[$line['branch_id']] ?? 0) + $line['amount'];
        }

        return array_map(
            fn (int $branchId, int $amount): array => ['branch_id' => $branchId, 'amount' => $amount],
            array_keys($totals),
            array_values($totals),
        );
    }

    private function assertCanRecord(int $subscriberId, string $month, string $to): void
    {
        if ($to >= Carbon::now(self::TIMEZONE)->toDateString()) {
            throw ValidationException::withMessages([
                'month' => ['The depreciation month has not ended yet.'],
            ]);
        }

        $lastMonth = $this->lastRunMonth($subscriberId);
        if ($lastMonth !== null && $lastMonth >= $month) {
            throw ValidationException::withMessages([
                'month' => ['Depreciation is already recorded through '.$lastMonth.'.'],
            ]);
        }

        $this->assertPostable($subscriberId, $to, 'month');
    }

    private function lastRunMonth(int $subscriberId): ?string
    {
        return DepreciationRun::query()
            ->where('subscriber_id', $subscriberId)
            ->whereNull('cancelled_at')
            ->max('month');
    }

    private function runDepreciation(int $assetId): int
    {
        return (int) DepreciationLine::query()
            ->join('depreciation_runs as dr', 'dr.id', '=', 'depreciation_lines.depreciation_run_id')
            ->where('depreciation_lines.fixed_asset_id', $assetId)
            ->whereNull('dr.cancelled_at')
            ->sum('depreciation_lines.amount');
    }

    /**
     * @param  Builder<FixedAsset>  $query
     * @return Builder<FixedAsset>
     */
    private function withRunDepreciation(Builder $query): Builder
    {
        return $query->withSum([
            'depreciationLines as run_depreciation' => fn ($lines) => $lines->whereHas('run', fn ($run) => $run->whereNull('cancelled_at')),
        ], 'amount');
    }

    private function fresh(FixedAsset $asset): FixedAsset
    {
        return $this->withRunDepreciation(FixedAsset::query())
            ->with(self::ASSET_RELATIONS)
            ->findOrFail($asset->id);
    }

    private function monthEnd(string $month): string
    {
        return Carbon::createFromFormat('!Y-m', $month, self::TIMEZONE)->endOfMonth()->toDateString();
    }

    private function assertAllBranches(User $user): void
    {
        if (! $user->hasAllBranchAccess()) {
            abort(403, 'Depreciation requires access to all branches.');
        }
    }

    private function assertNotFuture(string $date, string $field): void
    {
        if ($date > Carbon::now(self::TIMEZONE)->toDateString()) {
            throw ValidationException::withMessages([
                $field => ['The date cannot be in the future.'],
            ]);
        }
    }

    private function assertPostable(int $subscriberId, string $date, string $field): void
    {
        $lockedUntil = AccountingPeriodLock::query()->where('subscriber_id', $subscriberId)->value('locked_until');
        if ($lockedUntil !== null && $date <= Carbon::parse($lockedUntil)->toDateString()) {
            throw ValidationException::withMessages([
                $field => ['Accounting period is locked until '.Carbon::parse($lockedUntil)->toDateString().'.'],
            ]);
        }

        $this->fiscalYearGuard->assertOpen($subscriberId, $date, $field);
    }

    /**
     * @return list<int>|null
     */
    private function allowedBranchIds(User $user, Subscriber $subscriber, mixed $branchId): ?array
    {
        if (! filled($branchId)) {
            return $user->scopedBranchIds(null);
        }

        $branchId = (int) $branchId;

        if (! Branch::query()->where('subscriber_id', $subscriber->id)->whereKey($branchId)->exists()) {
            throw ValidationException::withMessages([
                'branch_id' => ['The selected branch is invalid.'],
            ]);
        }

        if (! $user->canSeeBranch($branchId)) {
            throw ValidationException::withMessages([
                'branch_id' => ['You do not have access to this branch.'],
            ]);
        }

        return [$branchId];
    }

    private function assertOwnsAsset(Subscriber $subscriber, FixedAsset $asset): void
    {
        if ((int) $asset->subscriber_id !== (int) $subscriber->id) {
            abort(404);
        }
    }

    private function parseDate(string $value): string
    {
        return Carbon::parse($value, self::TIMEZONE)->toDateString();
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
}

<?php

namespace App\Services\Subscriber;

use App\Enums\Subscriber\CardNetwork;
use App\Models\Subscriber\AccountingPeriodLock;
use App\Models\Subscriber\Branch;
use App\Models\Subscriber\CardSettlement;
use App\Models\Subscriber\Subscriber;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Clears mada / card sales from their under-settlement accounts into the bank, booking the acquirer fee and its VAT.
 */
class CardSettlementService
{
    private const TIMEZONE = 'Asia/Riyadh';

    private const RELATIONS = ['branch', 'creator', 'voider'];

    public function __construct(
        private TreasuryService $treasuryService,
        private JournalPostingService $journalPostingService,
        private FiscalYearGuard $fiscalYearGuard,
    ) {}

    /**
     * @param  array{branch_id?: int|null, network?: string|null, from?: string|null, to?: string|null}  $filters
     * @return array{balances: list<array<string, mixed>>, totals: array{mada: int, card: int}, settlements: Collection<int, CardSettlement>}
     */
    public function index(User $user, array $filters = []): array
    {
        $subscriber = $this->subscriberOrFail($user);
        $branchIds = $this->allowedBranchIds($user, $subscriber, $filters['branch_id'] ?? null);
        $today = Carbon::now(self::TIMEZONE)->toDateString();

        $balances = $this->treasuryService->cardBalances($subscriber->id, $branchIds, $today);
        $branches = Branch::query()
            ->where('subscriber_id', $subscriber->id)
            ->when($branchIds !== null, fn ($query) => $query->whereIn('id', $branchIds))
            ->orderBy('id')
            ->get(['id', 'code', 'name']);

        $rows = $branches->map(fn (Branch $branch): array => [
            'branch_id' => (int) $branch->id,
            'code' => $branch->code,
            'name' => $branch->name,
            'mada' => $balances[$branch->id]['mada'] ?? 0,
            'card' => $balances[$branch->id]['card'] ?? 0,
        ])->values()->all();

        $settlements = CardSettlement::query()
            ->with(self::RELATIONS)
            ->where('subscriber_id', $subscriber->id)
            ->when($branchIds !== null, fn ($query) => $query->whereIn('branch_id', $branchIds))
            ->when(filled($filters['network'] ?? null), fn ($query) => $query->where('network', (string) $filters['network']))
            ->when(filled($filters['from'] ?? null), fn ($query) => $query->whereDate('settle_date', '>=', $this->parseDate((string) $filters['from'])))
            ->when(filled($filters['to'] ?? null), fn ($query) => $query->whereDate('settle_date', '<=', $this->parseDate((string) $filters['to'])))
            ->orderByDesc('settle_date')
            ->orderByDesc('id')
            ->get();

        return [
            'balances' => $rows,
            'totals' => [
                'mada' => array_sum(array_column($rows, 'mada')),
                'card' => array_sum(array_column($rows, 'card')),
            ],
            'settlements' => $settlements,
        ];
    }

    /**
     * @param  array{branch_id: int, network?: string|null, settle_date: string, gross: int, fee?: int|null, fee_tax?: int|null, reference?: string|null}  $data
     */
    public function create(User $user, array $data): CardSettlement
    {
        $subscriber = $this->subscriberOrFail($user);
        $branchId = (int) $data['branch_id'];
        $this->allowedBranchIds($user, $subscriber, $branchId);

        $network = CardNetwork::tryFrom((string) ($data['network'] ?? '')) ?? CardNetwork::Mada;
        $settleDate = $this->parseDate((string) $data['settle_date']);
        $gross = (int) $data['gross'];
        $fee = (int) ($data['fee'] ?? 0);
        $feeTax = (int) ($data['fee_tax'] ?? 0);

        if ($settleDate > Carbon::now(self::TIMEZONE)->toDateString()) {
            throw ValidationException::withMessages([
                'settle_date' => ['The settlement date cannot be in the future.'],
            ]);
        }

        if ($fee + $feeTax > $gross) {
            throw ValidationException::withMessages([
                'fee' => ['Fee and fee tax cannot exceed the gross amount.'],
            ]);
        }

        $this->assertPostable($subscriber->id, $settleDate, 'settle_date');

        $settlement = DB::transaction(function () use ($user, $subscriber, $branchId, $network, $settleDate, $gross, $fee, $feeTax, $data): CardSettlement {
            Subscriber::query()->whereKey($subscriber->id)->lockForUpdate()->first();

            $available = $this->treasuryService->cardBalances($subscriber->id, [$branchId], $settleDate)[$branchId][$network->value] ?? 0;
            if ($gross > $available) {
                throw ValidationException::withMessages([
                    'gross' => ['The settlement exceeds the branch '.$network->value.' balance of '.number_format(max(0, $available) / 100, 2).' SAR.'],
                ]);
            }

            $settlement = CardSettlement::query()->create([
                'subscriber_id' => $subscriber->id,
                'branch_id' => $branchId,
                'network' => $network,
                'settle_date' => $settleDate,
                'gross' => $gross,
                'fee' => $fee,
                'fee_tax' => $feeTax,
                'reference' => filled($data['reference'] ?? null) ? trim((string) $data['reference']) : null,
                'created_by' => $user->id,
            ]);

            $this->journalPostingService->postCardSettlement($settlement, $user->id);

            return $settlement;
        });

        return $settlement->load(self::RELATIONS);
    }

    public function void(User $user, CardSettlement $settlement, string $reason): CardSettlement
    {
        $subscriber = $this->subscriberOrFail($user);
        if ((int) $settlement->subscriber_id !== (int) $subscriber->id) {
            abort(404);
        }

        $this->allowedBranchIds($user, $subscriber, (int) $settlement->branch_id);

        if ($settlement->isVoided()) {
            throw ValidationException::withMessages([
                'settlement' => ['This settlement is already voided.'],
            ]);
        }

        $this->assertPostable($subscriber->id, $settlement->settle_date?->toDateString() ?? '', 'settlement');

        DB::transaction(function () use ($user, $settlement, $reason): void {
            $settlement->forceFill([
                'voided_at' => now(),
                'void_reason' => trim($reason),
                'voided_by' => $user->id,
            ])->save();

            $this->journalPostingService->reverse((int) $settlement->subscriber_id, AutoJournalService::SOURCE_CARD_SETTLEMENT, (int) $settlement->id, $user->id, trim($reason));
        });

        return $settlement->load(self::RELATIONS);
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

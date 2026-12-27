<?php

namespace App\Services\Subscriber;

use App\Enums\Subscriber\ExamFollowUpCloseReason;
use App\Enums\Subscriber\ExamFollowUpStatus;
use App\Enums\Subscriber\PrescriptionStatus;
use App\Enums\Subscriber\PrescriptionType;
use App\Models\Subscriber\ExamFollowUp;
use App\Models\Subscriber\Invoice;
use App\Models\Subscriber\Prescription;
use App\Models\Subscriber\SaleHold;
use App\Models\Subscriber\Subscriber;
use App\Models\User;
use App\Support\BusinessTime;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class FollowUpService
{
    public function __construct(private AuditLogger $auditLogger) {}

    /**
     * @param  array{
     *     branch_id?: int|null,
     *     status?: string|null,
     *     q?: string|null,
     *     per_page?: int|null
     * }  $filters
     * @return array{
     *     paginator: LengthAwarePaginator<int, ExamFollowUp>,
     *     kpis: array{open: int, open_with_hold: int, sold_today: int, sold_today_total: int, closed_month: int}
     * }
     */
    public function list(User $user, array $filters = []): array
    {
        $subscriber = $this->subscriberOrFail($user);

        $status = (string) ($filters['status'] ?? ExamFollowUpStatus::Open->value);
        if ($status === 'closed') {
            $statusValues = [ExamFollowUpStatus::Closed->value, ExamFollowUpStatus::Sold->value];
        } else {
            $statusValues = [ExamFollowUpStatus::Open->value];
        }

        $query = ExamFollowUp::query()
            ->with([
                'customer',
                'branch',
                'prescription.examiner',
                'saleHold',
                'invoice',
                'closedBy',
            ])
            ->where('subscriber_id', $subscriber->id)
            ->whereIn('status', $statusValues)
            ->orderByDesc('id');

        $this->applyBranchScope($query, $user, $filters['branch_id'] ?? null);

        if (filled($filters['q'] ?? null)) {
            $q = trim((string) $filters['q']);
            $query->whereHas('customer', function (Builder $customerQuery) use ($q): void {
                $customerQuery->where('name', 'like', '%'.$q.'%')
                    ->orWhere('phone', 'like', '%'.$q.'%');
            });
        }

        /** @var LengthAwarePaginator<int, ExamFollowUp> $paginator */
        $paginator = $query->paginate((int) ($filters['per_page'] ?? 25));

        return [
            'paginator' => $paginator,
            'kpis' => $this->kpis($subscriber, $user),
        ];
    }

    public function ensureForPrescription(Prescription $prescription): ?ExamFollowUp
    {
        if ($prescription->status !== PrescriptionStatus::Final) {
            return null;
        }

        if (! $prescription->needs_glasses) {
            return null;
        }

        return ExamFollowUp::query()->firstOrCreate(
            ['prescription_id' => $prescription->id],
            [
                'subscriber_id' => $prescription->subscriber_id,
                'branch_id' => $prescription->branch_id,
                'customer_id' => $prescription->customer_id,
                'status' => ExamFollowUpStatus::Open,
            ],
        );
    }

    /**
     * Default: glasses needed for distance/reading/progressive with at least one sphere/add.
     * Contacts default to false unless explicitly requested.
     *
     * @param  array<string, mixed>  $data
     */
    public function resolveNeedsGlasses(PrescriptionType $type, array $data, ?bool $explicit = null): bool
    {
        if ($explicit !== null) {
            return $explicit;
        }

        if ($type === PrescriptionType::Contact) {
            return false;
        }

        return filled($data['od_sph'] ?? null)
            || filled($data['os_sph'] ?? null)
            || filled($data['od_add'] ?? null)
            || filled($data['os_add'] ?? null);
    }

    /**
     * @param  array{reason: string, note?: string|null}  $data
     */
    public function close(User $user, ExamFollowUp $followUp, array $data): ExamFollowUp
    {
        $followUp = $this->findForSubscriber($user, $followUp);

        if ($followUp->status !== ExamFollowUpStatus::Open) {
            throw ValidationException::withMessages([
                'follow_up' => ['Only open follow-ups can be closed.'],
            ]);
        }

        $reason = ExamFollowUpCloseReason::from((string) $data['reason']);

        return DB::transaction(function () use ($user, $followUp, $reason, $data): ExamFollowUp {
            $followUp->forceFill([
                'status' => ExamFollowUpStatus::Closed,
                'reason' => $reason,
                'note' => $data['note'] ?? null,
                'closed_by' => $user->id,
                'closed_at' => now(),
            ])->save();

            $this->auditLogger->record($user, 'follow_up.closed', $followUp, null, [
                'reason' => $reason->value,
                'note' => $data['note'] ?? null,
                'prescription_id' => $followUp->prescription_id,
            ]);

            return $this->findForSubscriber($user, $followUp->fresh());
        });
    }

    /**
     * Start or resume a POS cart for this exam follow-up.
     *
     * @return array{follow_up: ExamFollowUp, hold: SaleHold, resumed: bool}
     */
    public function startSale(User $user, ExamFollowUp $followUp): array
    {
        $followUp = $this->findForSubscriber($user, $followUp);

        if ($followUp->status !== ExamFollowUpStatus::Open) {
            throw ValidationException::withMessages([
                'follow_up' => ['Only open follow-ups can start a sale.'],
            ]);
        }

        $subscriber = $this->subscriberOrFail($user);
        $prescription = $followUp->prescription()->with(['customer', 'examiner', 'branch'])->firstOrFail();

        return DB::transaction(function () use ($user, $subscriber, $followUp, $prescription): array {
            $existing = SaleHold::query()
                ->where('subscriber_id', $subscriber->id)
                ->where('prescription_id', $prescription->id)
                ->first();

            if ($existing !== null) {
                if ((int) $followUp->sale_hold_id !== (int) $existing->id) {
                    $followUp->forceFill(['sale_hold_id' => $existing->id])->save();
                }

                return [
                    'follow_up' => $this->findForSubscriber($user, $followUp->fresh()),
                    'hold' => $existing,
                    'resumed' => true,
                ];
            }

            $hold = SaleHold::query()->create([
                'subscriber_id' => $subscriber->id,
                'branch_id' => $followUp->branch_id,
                'cashier_id' => $user->id,
                'prescription_id' => $prescription->id,
                'label' => 'فحص #'.$prescription->id.' · '.$prescription->customer?->name,
                'payload' => [
                    'customer_id' => $prescription->customer_id,
                    'prescription_id' => $prescription->id,
                    'branch_id' => $followUp->branch_id,
                    'lines' => [],
                    'exam' => [
                        'id' => $prescription->id,
                        'type' => $prescription->type?->value,
                        'od_summary' => $prescription->odSummary(),
                        'os_summary' => $prescription->osSummary(),
                        'pd_far' => $prescription->pd_far,
                        'examiner' => $prescription->examiner?->name,
                        'examined_at' => $prescription->examined_at?->toIso8601String(),
                    ],
                ],
            ]);

            $followUp->forceFill(['sale_hold_id' => $hold->id])->save();

            return [
                'follow_up' => $this->findForSubscriber($user, $followUp->fresh()),
                'hold' => $hold,
                'resumed' => false,
            ];
        });
    }

    public function markSoldForPrescription(User $user, int $prescriptionId, Invoice $invoice): void
    {
        $followUp = ExamFollowUp::query()
            ->where('subscriber_id', $user->subscriber_id)
            ->where('prescription_id', $prescriptionId)
            ->where('status', ExamFollowUpStatus::Open->value)
            ->first();

        if ($followUp === null) {
            return;
        }

        $followUp->forceFill([
            'status' => ExamFollowUpStatus::Sold,
            'invoice_id' => $invoice->id,
            'closed_by' => $user->id,
            'closed_at' => now(),
        ])->save();

        if ($followUp->sale_hold_id !== null) {
            SaleHold::query()
                ->whereKey($followUp->sale_hold_id)
                ->delete();
        }
    }

    public function findForSubscriber(User $user, ExamFollowUp $followUp): ExamFollowUp
    {
        $subscriber = $this->subscriberOrFail($user);

        if ((int) $followUp->subscriber_id !== (int) $subscriber->id) {
            abort(404);
        }

        $this->assertBranchVisible($user, (int) $followUp->branch_id);

        return $followUp->load([
            'customer',
            'branch',
            'prescription.examiner',
            'saleHold',
            'invoice',
            'closedBy',
        ]);
    }

    /**
     * @return array{open: int, open_with_hold: int, sold_today: int, sold_today_total: int, closed_month: int}
     */
    private function kpis(Subscriber $subscriber, User $user): array
    {
        $openQuery = ExamFollowUp::query()
            ->where('subscriber_id', $subscriber->id)
            ->where('status', ExamFollowUpStatus::Open->value);
        $this->applyBranchScope($openQuery, $user, null);

        $open = (clone $openQuery)->count();
        $openWithHold = (clone $openQuery)->whereNotNull('sale_hold_id')->count();

        $soldTodayQuery = ExamFollowUp::query()
            ->where('subscriber_id', $subscriber->id)
            ->where('status', ExamFollowUpStatus::Sold->value)
            ->whereBetween('closed_at', BusinessTime::day(now(BusinessTime::TIMEZONE)));
        $this->applyBranchScope($soldTodayQuery, $user, null);

        $soldToday = (clone $soldTodayQuery)->count();
        $soldTodayTotal = (int) Invoice::query()
            ->whereIn('id', (clone $soldTodayQuery)->whereNotNull('invoice_id')->pluck('invoice_id'))
            ->sum('total');

        $closedMonthQuery = ExamFollowUp::query()
            ->where('subscriber_id', $subscriber->id)
            ->where('status', ExamFollowUpStatus::Closed->value)
            ->where('closed_at', '>=', BusinessTime::dayStart(now(BusinessTime::TIMEZONE)->startOfMonth()));
        $this->applyBranchScope($closedMonthQuery, $user, null);

        return [
            'open' => $open,
            'open_with_hold' => $openWithHold,
            'sold_today' => $soldToday,
            'sold_today_total' => $soldTodayTotal,
            'closed_month' => $closedMonthQuery->count(),
        ];
    }

    /**
     * @param  Builder<ExamFollowUp>  $query
     */
    private function applyBranchScope(Builder $query, User $user, mixed $requestedBranchId): void
    {
        if (filled($requestedBranchId)) {
            $query->where('branch_id', (int) $requestedBranchId);

            return;
        }

        $branchIds = $user->visibleBranchIds();

        if ($branchIds !== null) {
            $query->whereIn('branch_id', $branchIds);
        }
    }

    private function assertBranchVisible(User $user, int $branchId): void
    {
        if (! $user->canSeeBranch($branchId)) {
            abort(404);
        }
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

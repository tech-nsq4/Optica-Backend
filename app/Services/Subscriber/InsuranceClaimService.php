<?php

namespace App\Services\Subscriber;

use App\Contracts\Insurance\InsuranceGateway;
use App\Enums\Subscriber\ClaimSource;
use App\Enums\Subscriber\ClaimStatus;
use App\Enums\Subscriber\ClaimType;
use App\Enums\Subscriber\CustomerIdentityType;
use App\Enums\Subscriber\InvoicePaymentStatus;
use App\Enums\Subscriber\PaymentMethod;
use App\Enums\Subscriber\PaymentStatus;
use App\Enums\Subscriber\SequenceType;
use App\Models\Subscriber\Branch;
use App\Models\Subscriber\Claim;
use App\Models\Subscriber\Customer;
use App\Models\Subscriber\Invoice;
use App\Models\Subscriber\Payment;
use App\Models\User;
use App\Support\BusinessTime;
use Carbon\Carbon;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class InsuranceClaimService
{
    /** Days covered by the payment speed and rejection rate. */
    private const STATS_WINDOW_DAYS = 90;

    public function __construct(
        private InsuranceGateway $gateway,
        private SequenceService $sequenceService,
        private AuditLogger $auditLogger,
        private JournalPostingService $journalPostingService,
        private AccountingPeriodGuard $accountingPeriodGuard,
        private InsuranceReceivableService $insuranceReceivableService,
    ) {}

    /**
     * @param  array{status?: string|null, statuses?: list<string>, q?: string|null, insurer?: int|string|null, page?: int|null}  $filters
     * @return LengthAwarePaginator<int, Claim>
     */
    public function list(User $user, array $filters = []): LengthAwarePaginator
    {
        $query = $this->listedClaims($user, $filters)
            ->with(['customer:id,name,phone', 'insurer:id,name,name_ar,nphies_payer_id', 'invoice:id,number', 'branch:id,code,name', 'preauth:id,number,approved_amount', 'usedByClaim.invoice:id,number'])
            ->latest('id');

        if (filled($filters['status'] ?? null)) {
            $query->where('status', $filters['status']);
        }

        if (filled($filters['statuses'] ?? null)) {
            $query->whereIn('status', $filters['statuses']);
        }

        return $query->paginate(perPage: 20, page: max(1, (int) ($filters['page'] ?? 1)));
    }

    /**
     * Claims per status for the current search and insurer, across every page.
     *
     * @param  array{q?: string|null, insurer?: int|string|null}  $filters
     * @return array<string, int>
     */
    public function statusCounts(User $user, array $filters = []): array
    {
        $counts = $this->listedClaims($user, $filters)
            ->toBase()
            ->groupBy('status')
            ->selectRaw('status, COUNT(*) as aggregate')
            ->pluck('aggregate', 'status');

        return collect(ClaimStatus::cases())
            ->mapWithKeys(fn (ClaimStatus $status): array => [$status->value => (int) ($counts[$status->value] ?? 0)])
            ->all();
    }

    /**
     * @param  array{q?: string|null, insurer?: int|string|null}  $filters
     * @return Builder<Claim>
     */
    private function listedClaims(User $user, array $filters): Builder
    {
        $branchIds = $user->visibleBranchIds();
        $search = trim((string) ($filters['q'] ?? ''));

        return Claim::query()
            ->where('subscriber_id', $user->subscriber_id)
            ->where('type', '!=', ClaimType::Eligibility->value)
            ->when($branchIds !== null, fn (Builder $query) => $query->whereIn('branch_id', $branchIds))
            ->when(filled($filters['insurer'] ?? null), fn (Builder $query) => $query->where('insurer_id', (int) $filters['insurer']))
            ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $match) => $match
                ->where('number', 'like', '%'.$search.'%')
                ->orWhereHas('customer', fn (Builder $customer) => $customer
                    ->where('name', 'like', '%'.$search.'%')
                    ->orWhere('phone', 'like', '%'.$search.'%'))
                ->orWhereHas('invoice', fn (Builder $invoice) => $invoice->where('number', 'like', '%'.$search.'%'))));
    }

    /**
     * Figures above the claims list. They follow the insurer filter, never the status filter or the page.
     *
     * @param  array{insurer?: int|string|null}  $filters
     * @return array{outstanding_amount: int, outstanding_invoices: int, draft_count: int, avg_payment_days: int|null, rejected_pct: int|null, window_days: int}
     */
    public function stats(User $user, array $filters = []): array
    {
        $insurerId = filled($filters['insurer'] ?? null) ? (int) $filters['insurer'] : null;
        $branchIds = $user->visibleBranchIds();
        $since = BusinessTime::dayStart(Carbon::now(BusinessTime::TIMEZONE)->subDays(self::STATS_WINDOW_DAYS));

        $claims = Claim::query()
            ->where('subscriber_id', $user->subscriber_id)
            ->where('type', ClaimType::Claim)
            ->when($branchIds !== null, fn ($query) => $query->whereIn('branch_id', $branchIds));
        $insurerClaims = $claims->clone()
            ->when($insurerId !== null, fn ($query) => $query->where('insurer_id', $insurerId));

        $avgPaymentDays = $insurerClaims->clone()
            ->where('status', ClaimStatus::Paid)
            ->whereNotNull('submitted_at')
            ->where('paid_at', '>=', $since)
            ->get(['submitted_at', 'paid_at'])
            ->avg(fn (Claim $claim): int => max(0, (int) $claim->submitted_at->copy()->setTimezone(BusinessTime::TIMEZONE)->startOfDay()
                ->diffInDays($claim->paid_at->copy()->setTimezone(BusinessTime::TIMEZONE)->startOfDay())));

        // A claim paid straight after submission never gets a decision date.
        $decided = $insurerClaims->clone()
            ->whereIn('status', [ClaimStatus::Approved, ClaimStatus::PartiallyApproved, ClaimStatus::Rejected, ClaimStatus::Paid])
            ->whereRaw('COALESCE(decided_at, paid_at) >= ?', [$since->toDateTimeString()]);
        $decidedCount = $decided->clone()->count();
        $receivable = $this->insuranceReceivableService->aging($user, ['insurer_id' => $insurerId])['totals'];

        return [
            'outstanding_amount' => $receivable['amount'],
            'outstanding_invoices' => $receivable['invoices'],
            // Sending drafts is never limited to one insurer, so neither is their count.
            'draft_count' => $claims->clone()->where('status', ClaimStatus::Draft)->count(),
            'avg_payment_days' => $avgPaymentDays === null ? null : (int) round($avgPaymentDays),
            'rejected_pct' => $decidedCount === 0
                ? null
                : (int) round($decided->clone()->where('status', ClaimStatus::Rejected)->count() / $decidedCount * 100),
            'window_days' => self::STATS_WINDOW_DAYS,
        ];
    }

    public function findForSubscriber(User $user, Claim $claim): Claim
    {
        if ((int) $claim->subscriber_id !== (int) $user->subscriber_id || ! $user->canSeeBranch((int) $claim->branch_id)) {
            abort(404);
        }

        return $claim->load(['customer', 'insurer', 'invoice.lines', 'branch', 'prescription']);
    }

    /**
     * @param  array{customer_id: int, branch_id?: int|null}  $data
     * @return array{claim: Claim, eligibility: array<string, mixed>}
     */
    public function checkEligibility(User $user, array $data): array
    {
        $customer = Customer::query()
            ->with('currentInsurance.insurer')
            ->where('subscriber_id', $user->subscriber_id)
            ->whereKey((int) $data['customer_id'])
            ->whereNull('archived_at')
            ->first();

        if ($customer === null) {
            throw ValidationException::withMessages([
                'customer_id' => ['The selected customer is invalid.'],
            ]);
        }

        $identity = preg_replace('/\D+/', '', (string) ($customer->national_id ?? '')) ?? '';
        if ($identity === '') {
            throw ValidationException::withMessages([
                'customer_id' => ['Customer national ID / iqama is required for eligibility checks.'],
            ]);
        }

        $identityType = $customer->identity_type?->value
            ?? (str_starts_with($identity, '1')
                ? CustomerIdentityType::NationalId->value
                : CustomerIdentityType::Iqama->value);

        $branchId = (int) ($data['branch_id'] ?? $user->workingBranchId() ?? $customer->last_branch_id ?? 0);
        $branch = null;

        if ($branchId > 0) {
            $branch = Branch::query()
                ->where('subscriber_id', $user->subscriber_id)
                ->whereKey($branchId)
                ->first();
        }

        $branch ??= Branch::query()
            ->where('subscriber_id', $user->subscriber_id)
            ->where('is_active', true)
            ->orderBy('id')
            ->first();

        if ($branch === null) {
            throw ValidationException::withMessages([
                'branch_id' => ['A branch is required for eligibility checks.'],
            ]);
        }

        $requestId = (string) Str::uuid();
        $result = $this->gateway->checkEligibility([
            'request_id' => $requestId,
            'provider_id' => $branch->provider_id,
            'identity_type' => $identityType,
            'identity' => $identity,
            'customer' => [
                'id' => $customer->id,
                'name' => $customer->name,
                'birth_date' => $customer->birth_date?->toDateString(),
                'gender' => $customer->gender?->value,
            ],
        ]);

        $claim = DB::transaction(function () use ($user, $customer, $branch, $result, $requestId): Claim {
            $number = $this->sequenceService->nextSubscriberNumber((int) $user->subscriber_id, SequenceType::Claim, $this->sequenceService->formatClaimNumber(...), Claim::class);

            return Claim::query()->create([
                'uuid' => $requestId,
                'subscriber_id' => $user->subscriber_id,
                'branch_id' => $branch->id,
                'customer_id' => $customer->id,
                'insurer_id' => $customer->currentInsurance?->insurer_id,
                'invoice_id' => null,
                'prescription_id' => null,
                'preauth_id' => null,
                'number' => $number,
                'type' => ClaimType::Eligibility,
                'status' => ClaimStatus::Approved,
                'source' => ClaimSource::Gateway,
                'amount' => 0,
                'approved_amount' => null,
                'gateway_ref' => $result['policies'][0]['reference'] ?? null,
                'rejection_reason' => $result['status'] === 'eligible' ? null : ($result['message'] ?? $result['status']),
                'response' => $result['raw'],
                'eligibility_snapshot' => $result,
                'submitted_at' => now(),
                'decided_at' => now(),
                'created_by' => $user->id,
            ]);
        });

        $this->auditLogger->record($user, 'insurance.eligibility', $claim, null, [
            'status' => $result['status'],
            'customer_id' => $customer->id,
        ]);

        return ['claim' => $claim->fresh(['customer', 'insurer', 'branch']), 'eligibility' => $result];
    }

    public function createDraftFromInvoice(User $user, Invoice $invoice, ?Claim $preauth = null): ?Claim
    {
        $insuranceShare = (int) $invoice->insurance_share;
        if ($insuranceShare <= 0 || $invoice->customer_id === null) {
            return null;
        }

        $existing = Claim::query()
            ->where('subscriber_id', $invoice->subscriber_id)
            ->where('invoice_id', $invoice->id)
            ->where('type', ClaimType::Claim)
            ->first();

        if ($existing !== null) {
            return $existing;
        }

        $invoice->loadMissing('customer.currentInsurance');

        $number = $this->sequenceService->nextSubscriberNumber((int) $invoice->subscriber_id, SequenceType::Claim, $this->sequenceService->formatClaimNumber(...), Claim::class);

        return Claim::query()->create([
            'uuid' => (string) Str::uuid(),
            'subscriber_id' => $invoice->subscriber_id,
            'branch_id' => $invoice->branch_id,
            'customer_id' => $invoice->customer_id,
            'insurer_id' => $invoice->customer?->currentInsurance?->insurer_id,
            'invoice_id' => $invoice->id,
            'prescription_id' => $preauth?->prescription_id,
            'preauth_id' => $preauth?->id,
            'number' => $number,
            'type' => ClaimType::Claim,
            'status' => ClaimStatus::Draft,
            'source' => ClaimSource::Draft,
            'amount' => $insuranceShare,
            'approved_amount' => null,
            'created_by' => $user->id,
        ]);
    }

    public function submit(User $user, Claim $claim): Claim
    {
        $claim = $this->findForSubscriber($user, $claim);

        if (! $claim->status->canSubmit()) {
            throw ValidationException::withMessages([
                'claim' => ['Only draft claims can be submitted.'],
            ]);
        }

        if ($claim->type === ClaimType::Eligibility) {
            throw ValidationException::withMessages([
                'claim' => ['Eligibility records cannot be submitted as claims.'],
            ]);
        }

        $payload = $this->buildGatewayPayload($claim);
        $result = $this->gateway->submitClaim($payload);

        return $this->applyGatewayResult($user, $claim, $result, ClaimSource::Gateway);
    }

    /**
     * One failing draft does not hold back the others; it stays a draft and is reported with its reason.
     *
     * @return array{submitted: int, claims: list<Claim>, failures: list<array{id: int, number: string|null, code: string, message: string}>}
     */
    public function submitDrafts(User $user): array
    {
        $branchIds = $user->visibleBranchIds();

        $drafts = Claim::query()
            ->with(['customer', 'insurer', 'invoice.lines', 'branch', 'prescription'])
            ->where('subscriber_id', $user->subscriber_id)
            ->where('type', ClaimType::Claim)
            ->where('status', ClaimStatus::Draft)
            ->when($branchIds !== null, fn ($query) => $query->whereIn('branch_id', $branchIds))
            ->orderBy('id')
            ->get();

        $submitted = [];
        $failures = [];
        $unreachable = null;

        foreach ($drafts as $draft) {
            $code = 'gateway_unreachable';
            $message = $unreachable;

            if ($unreachable === null) {
                try {
                    $submitted[] = $this->submit($user, $draft);

                    continue;
                } catch (ValidationException $exception) {
                    $code = 'invalid_claim';
                    $message = $exception->getMessage();
                } catch (RuntimeException $exception) {
                    report($exception);
                    $message = 'The insurance gateway could not process this claim.';

                    if ($exception->getPrevious() instanceof ConnectionException) {
                        // Every other draft would wait for the same timeout.
                        $message = $unreachable = 'The insurance gateway is unreachable.';
                    } else {
                        $code = 'gateway_error';
                    }
                }
            }

            $failures[] = [
                'id' => (int) $draft->id,
                'number' => $draft->number,
                'code' => $code,
                'message' => (string) $message,
            ];
        }

        return ['submitted' => count($submitted), 'claims' => $submitted, 'failures' => $failures];
    }

    /**
     * @param  array{status: string, reference?: string|null, message?: string|null, approved_amount?: int|null, approvedAmount?: int|null}  $payload
     */
    public function applyWebhook(string $claimUuid, array $payload): Claim
    {
        $claim = Claim::query()->where('uuid', $claimUuid)->firstOrFail();

        // A sale may already rest on the recorded answer, so a repeated or late reply cannot change it.
        if ($claim->type === ClaimType::Preauthorization && $claim->status->isTerminal()) {
            return $claim->load(['customer', 'insurer', 'invoice', 'branch']);
        }

        $approvedAmount = $payload['approved_amount']
            ?? $payload['approvedAmount']
            ?? null;

        $result = [
            'status' => (string) $payload['status'],
            'reference' => isset($payload['reference']) ? (string) $payload['reference'] : null,
            'message' => isset($payload['message']) ? (string) $payload['message'] : null,
            'approved_amount' => $approvedAmount === null ? null : (int) $approvedAmount,
            'raw' => $payload,
        ];

        return $this->applyGatewayResult(null, $claim, $result, ClaimSource::Gateway);
    }

    /**
     * @param  array{amount: int, paid_at?: string|null, reference?: string|null}  $data
     */
    public function recordPayment(User $user, Claim $claim, array $data): Claim
    {
        $claim = $this->findForSubscriber($user, $claim);
        $this->assertInvoiceClaim($claim);

        if (! in_array($claim->status, [ClaimStatus::Approved, ClaimStatus::PartiallyApproved, ClaimStatus::Submitted], true)) {
            throw ValidationException::withMessages([
                'claim' => ['Payment can only be recorded for approved or submitted claims.'],
            ]);
        }

        $amount = (int) $data['amount'];
        if ($amount <= 0) {
            throw ValidationException::withMessages([
                'amount' => ['Amount must be greater than zero.'],
            ]);
        }

        $paidOn = filled($data['paid_at'] ?? null)
            ? Carbon::parse((string) $data['paid_at'], 'Asia/Riyadh')->timezone('Asia/Riyadh')
            : Carbon::now('Asia/Riyadh');
        $this->accountingPeriodGuard->assertOpen((int) $claim->subscriber_id, $paidOn->toDateString(), 'paid_at');

        return DB::transaction(function () use ($user, $claim, $data, $amount): Claim {
            if ($claim->invoice_id !== null) {
                $insurancePayment = Payment::query()
                    ->where('invoice_id', $claim->invoice_id)
                    ->where('method', PaymentMethod::Insurance)
                    ->where('status', PaymentStatus::Pending)
                    ->lockForUpdate()
                    ->first();

                if ($insurancePayment !== null) {
                    $insurancePayment->forceFill([
                        'status' => PaymentStatus::Captured,
                        'reference' => $data['reference'] ?? $insurancePayment->reference,
                        'amount' => $amount,
                    ])->save();
                }
            }

            $claim->forceFill([
                'status' => ClaimStatus::Paid,
                'approved_amount' => $claim->approved_amount ?? $amount,
                'paid_at' => filled($data['paid_at'] ?? null) ? $data['paid_at'] : now(),
                'paid_reference' => $data['reference'] ?? null,
                'source' => ClaimSource::Manual,
            ])->save();

            $this->journalPostingService->postClaimPayment(
                $claim,
                $amount,
                filled($data['paid_at'] ?? null) ? Carbon::parse((string) $data['paid_at'], 'Asia/Riyadh') : now(),
                $user->id,
            );

            $this->auditLogger->record($user, 'insurance.payment', $claim, null, [
                'amount' => $amount,
                'reference' => $data['reference'] ?? null,
            ]);

            return $claim->fresh(['customer', 'insurer', 'invoice', 'branch']);
        });
    }

    public function writeOffToCustomer(User $user, Claim $claim): Claim
    {
        $claim = $this->findForSubscriber($user, $claim);
        $this->assertInvoiceClaim($claim);

        if (! in_array($claim->status, [ClaimStatus::Rejected, ClaimStatus::PartiallyApproved], true)
            && ! ($claim->status === ClaimStatus::Approved && (int) $claim->approved_amount < (int) $claim->amount)) {
            throw ValidationException::withMessages([
                'claim' => ['Only rejected or partially approved claims can be written off to the customer.'],
            ]);
        }

        $this->accountingPeriodGuard->assertTodayOpen((int) $claim->subscriber_id);

        return DB::transaction(function () use ($user, $claim): Claim {
            $invoice = $claim->invoice_id === null
                ? null
                : Invoice::query()->whereKey($claim->invoice_id)->lockForUpdate()->first();

            $newInsuranceShare = 0;

            if ($invoice !== null) {
                $newInsuranceShare = $claim->status === ClaimStatus::Rejected
                    ? 0
                    : min((int) $invoice->insurance_share, (int) ($claim->approved_amount ?? 0));
                $movedToCustomer = (int) $invoice->insurance_share - $newInsuranceShare;

                if ($movedToCustomer <= 0) {
                    throw ValidationException::withMessages([
                        'claim' => ['Nothing is left to write off on this claim.'],
                    ]);
                }

                $invoice->forceFill([
                    'insurance_share' => $newInsuranceShare,
                ])->save();

                $this->journalPostingService->postClaimWriteOff($claim, $movedToCustomer, $user->id);

                $insurancePayment = Payment::query()
                    ->where('invoice_id', $invoice->id)
                    ->where('method', PaymentMethod::Insurance)
                    ->where('status', PaymentStatus::Pending)
                    ->lockForUpdate()
                    ->first();

                if ($insurancePayment !== null) {
                    if ($newInsuranceShare === 0) {
                        $insurancePayment->delete();
                    } else {
                        $insurancePayment->forceFill(['amount' => $newInsuranceShare])->save();
                    }
                }

                $amountDue = (int) $invoice->total - $newInsuranceShare;
                $paid = (int) $invoice->paid;
                $invoice->forceFill([
                    'payment_status' => match (true) {
                        $paid >= $amountDue => InvoicePaymentStatus::Paid,
                        $paid > 0 => InvoicePaymentStatus::Partial,
                        default => InvoicePaymentStatus::Unpaid,
                    },
                ])->save();
            }

            $claim->forceFill([
                'status' => $newInsuranceShare > 0 ? $claim->status : ClaimStatus::Rejected,
                'rejection_reason' => $newInsuranceShare > 0 ? $claim->rejection_reason : ($claim->rejection_reason ?? 'Written off to customer'),
                'source' => ClaimSource::Manual,
                'decided_at' => $claim->decided_at ?? now(),
            ])->save();

            $this->auditLogger->record($user, 'insurance.write_off', $claim, null, [
                'invoice_id' => $claim->invoice_id,
            ]);

            return $claim->fresh(['customer', 'insurer', 'invoice', 'branch']);
        });
    }

    /**
     * @param  array{
     *     status: string,
     *     reference: string|null,
     *     message: string|null,
     *     approved_amount: int|null,
     *     raw: array<string, mixed>|null
     * }  $result
     */
    private function applyGatewayResult(?User $user, Claim $claim, array $result, ClaimSource $source): Claim
    {
        $gatewayStatus = $result['status'];
        $approvedAmount = $result['approved_amount'];

        if ($gatewayStatus === 'paid' && $claim->type === ClaimType::Preauthorization) {
            throw ValidationException::withMessages([
                'status' => ['A prior approval cannot be paid.'],
            ]);
        }

        $status = match ($gatewayStatus) {
            'pending' => ClaimStatus::Submitted,
            'approved' => ClaimStatus::Approved,
            'paid' => ClaimStatus::Paid,
            'rejected' => ClaimStatus::Rejected,
            default => throw ValidationException::withMessages([
                'status' => ['Unsupported gateway status.'],
            ]),
        };

        if ($status === ClaimStatus::Approved && $approvedAmount === null) {
            throw ValidationException::withMessages([
                'approved_amount' => ['approvedAmount is required for approved responses.'],
            ]);
        }

        if ($status === ClaimStatus::Approved
            && $approvedAmount !== null
            && $approvedAmount > 0
            && $approvedAmount < (int) $claim->amount) {
            $status = ClaimStatus::PartiallyApproved;
        }

        $claim->forceFill([
            'status' => $status,
            'source' => $source,
            'gateway_ref' => $result['reference'] ?? $claim->gateway_ref,
            'approved_amount' => $approvedAmount,
            'rejection_reason' => $status === ClaimStatus::Rejected ? ($result['message'] ?? 'Rejected by insurer') : null,
            'response' => $result['raw'],
            'submitted_at' => $claim->submitted_at ?? now(),
            'decided_at' => $status === ClaimStatus::Submitted ? null : now(),
            'paid_at' => $status === ClaimStatus::Paid ? now() : $claim->paid_at,
            'paid_reference' => $status === ClaimStatus::Paid ? ($result['reference'] ?? $claim->paid_reference) : $claim->paid_reference,
        ])->save();

        if ($user !== null) {
            $this->auditLogger->record($user, 'insurance.submit', $claim, null, [
                'status' => $status->value,
                'gateway_ref' => $claim->gateway_ref,
            ]);
        }

        return $claim->fresh(['customer', 'insurer', 'invoice', 'branch']);
    }

    /**
     * Prior approvals and eligibility checks carry no money, so they can never be collected or written off.
     */
    private function assertInvoiceClaim(Claim $claim): void
    {
        if ($claim->type !== ClaimType::Claim) {
            throw ValidationException::withMessages([
                'claim' => ['Only invoice claims can be paid or written off.'],
            ]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function buildGatewayPayload(Claim $claim): array
    {
        $claim->loadMissing(['customer.currentInsurance.insurer', 'invoice.lines', 'branch', 'prescription.examiner', 'insurer', 'preauth']);

        $customer = $claim->customer;
        $insurance = $customer?->currentInsurance;
        $invoice = $claim->invoice;
        $prescription = $claim->prescription;

        $lines = [];
        if ($invoice !== null) {
            foreach ($invoice->lines as $line) {
                $lines[] = [
                    'id' => (string) $line->id,
                    'invoice_id' => (string) $invoice->id,
                    'product_id' => $line->product_id === null ? null : (string) $line->product_id,
                    'name' => $line->name,
                    'quantity' => (int) $line->qty,
                    'price' => (int) $line->unit_price,
                ];
            }
        }

        $exam = null;
        if ($prescription !== null) {
            $exam = [
                'id' => (string) $prescription->id,
                'exam_date' => $prescription->examined_at?->toDateString(),
                'practitioner' => $prescription->examiner?->name,
                'values' => [
                    'right' => [
                        'sph' => $prescription->od_sph,
                        'cyl' => $prescription->od_cyl,
                        'axis' => $prescription->od_axis,
                        'add' => $prescription->od_add,
                        'prism' => $prescription->od_prism,
                        'base' => $prescription->od_base,
                        'va' => $prescription->od_va,
                    ],
                    'left' => [
                        'sph' => $prescription->os_sph,
                        'cyl' => $prescription->os_cyl,
                        'axis' => $prescription->os_axis,
                        'add' => $prescription->os_add,
                        'prism' => $prescription->os_prism,
                        'base' => $prescription->os_base,
                        'va' => $prescription->os_va,
                    ],
                    'pd' => $prescription->pd_far,
                    'pd_right' => $prescription->pd_od,
                    'pd_left' => $prescription->pd_os,
                    'pd_near' => $prescription->pd_near,
                ],
            ];
        }

        return [
            'request_id' => $claim->uuid,
            'type' => $claim->type === ClaimType::Preauthorization
                ? 'preauthorization'
                : 'claim',
            'provider_id' => $claim->branch?->provider_id,
            'customer' => [
                'id' => (string) $customer?->id,
                'name' => $customer?->name,
                'identity' => $customer?->national_id,
                'birth_date' => $customer?->birth_date?->toDateString(),
                'gender' => $customer?->gender?->value,
                'payer' => $claim->insurer?->nphies_payer_id ?? $insurance?->insurer?->nphies_payer_id,
                'policy' => $insurance?->policy_no,
                'member' => $insurance?->member_no,
                'expiry' => $insurance?->expires_at?->toDateString(),
            ],
            'exam' => $exam,
            'invoice' => $invoice === null ? null : [
                'id' => (string) $invoice->id,
                'number' => $invoice->number,
                'invoice_type' => $invoice->type?->value,
                'invoice_subtype' => $invoice->subtype?->value,
                'funding_mode' => ((int) $invoice->insurance_share > 0) ? 'split' : 'self',
                'insurer_name' => $claim->insurer?->name_ar ?? $claim->insurer?->name,
                'subtotal' => (int) $invoice->taxable,
                'discount' => (int) $invoice->discount,
                'tax' => (int) $invoice->vat,
                'total' => (int) $invoice->total,
                'insurance' => (int) $invoice->insurance_share,
                'created' => $invoice->issued_at?->toIso8601String(),
            ],
            'preauthorization' => $claim->preauth === null ? null : [
                'id' => $claim->preauth->uuid,
                'reference' => $claim->preauth->gateway_ref,
                'approvedAmount' => (int) $claim->preauth->approved_amount,
            ],
            'lines' => $lines,
            'amount' => (int) $claim->amount,
            'currency' => 'SAR',
        ];
    }
}

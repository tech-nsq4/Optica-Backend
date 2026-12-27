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
use Carbon\Carbon;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class InsuranceClaimService
{
    public function __construct(
        private InsuranceGateway $gateway,
        private SequenceService $sequenceService,
        private AuditLogger $auditLogger,
        private JournalPostingService $journalPostingService,
    ) {}

    /**
     * @param  array{status?: string|null, insurer?: int|string|null, page?: int|null}  $filters
     * @return LengthAwarePaginator<int, Claim>
     */
    public function list(User $user, array $filters = []): LengthAwarePaginator
    {
        $query = Claim::query()
            ->with(['customer:id,name,phone', 'insurer:id,name,name_ar,nphies_payer_id', 'invoice:id,number', 'branch:id,code,name'])
            ->where('subscriber_id', $user->subscriber_id)
            ->where('type', '!=', ClaimType::Eligibility->value)
            ->latest('id');

        if (filled($filters['status'] ?? null)) {
            $query->where('status', $filters['status']);
        }

        if (filled($filters['insurer'] ?? null)) {
            $query->where('insurer_id', (int) $filters['insurer']);
        }

        $branchIds = $user->visibleBranchIds();
        if ($branchIds !== null) {
            $query->whereIn('branch_id', $branchIds);
        }

        return $query->paginate(perPage: 20, page: max(1, (int) ($filters['page'] ?? 1)));
    }

    public function findForSubscriber(User $user, Claim $claim): Claim
    {
        if ((int) $claim->subscriber_id !== (int) $user->subscriber_id) {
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

    public function createDraftFromInvoice(User $user, Invoice $invoice): ?Claim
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
            'prescription_id' => null,
            'preauth_id' => null,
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
     * @return array{submitted: int, claims: list<Claim>}
     */
    public function submitDrafts(User $user): array
    {
        $drafts = Claim::query()
            ->with(['customer', 'insurer', 'invoice.lines', 'branch', 'prescription'])
            ->where('subscriber_id', $user->subscriber_id)
            ->where('type', ClaimType::Claim)
            ->where('status', ClaimStatus::Draft)
            ->orderBy('id')
            ->get();

        $submitted = [];
        foreach ($drafts as $draft) {
            $submitted[] = $this->submit($user, $draft);
        }

        return ['submitted' => count($submitted), 'claims' => $submitted];
    }

    /**
     * @param  array{status: string, reference?: string|null, message?: string|null, approved_amount?: int|null, approvedAmount?: int|null}  $payload
     */
    public function applyWebhook(string $claimUuid, array $payload): Claim
    {
        $claim = Claim::query()->where('uuid', $claimUuid)->firstOrFail();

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

        if (! in_array($claim->status, [ClaimStatus::Rejected, ClaimStatus::PartiallyApproved], true)
            && ! ($claim->status === ClaimStatus::Approved && (int) $claim->approved_amount < (int) $claim->amount)) {
            throw ValidationException::withMessages([
                'claim' => ['Only rejected or partially approved claims can be written off to the customer.'],
            ]);
        }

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
     * @return array<string, mixed>
     */
    private function buildGatewayPayload(Claim $claim): array
    {
        $claim->loadMissing(['customer.currentInsurance.insurer', 'invoice.lines', 'branch', 'prescription', 'insurer']);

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
            'preauthorization' => null,
            'lines' => $lines,
            'amount' => (int) $claim->amount,
            'currency' => 'SAR',
        ];
    }
}

<?php

namespace App\Services\Subscriber;

use App\Enums\Subscriber\ClaimSource;
use App\Enums\Subscriber\ClaimStatus;
use App\Enums\Subscriber\ClaimType;
use App\Enums\Subscriber\PrescriptionStatus;
use App\Enums\Subscriber\SequenceType;
use App\Models\Subscriber\Claim;
use App\Models\Subscriber\Customer;
use App\Models\Subscriber\Prescription;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class InsurancePreauthorizationService
{
    private const LIST_LIMIT = 50;

    public function __construct(
        private SequenceService $sequenceService,
        private AuditLogger $auditLogger,
    ) {}

    /**
     * @param  array{prescription_id?: int|null, customer_id?: int|null, branch_id?: int|null, usable?: bool|null}  $filters
     * @return Collection<int, Claim>
     */
    public function list(User $user, array $filters): Collection
    {
        $branchIds = $user->visibleBranchIds();

        return Claim::query()
            ->with(['customer', 'insurer', 'branch', 'usedByClaim.invoice'])
            ->where('subscriber_id', $user->subscriber_id)
            ->where('type', ClaimType::Preauthorization)
            ->when($branchIds !== null, fn (Builder $query) => $query->whereIn('branch_id', $branchIds))
            ->when(filled($filters['prescription_id'] ?? null), fn (Builder $query) => $query->where('prescription_id', (int) $filters['prescription_id']))
            ->when(filled($filters['customer_id'] ?? null), fn (Builder $query) => $query->where('customer_id', (int) $filters['customer_id']))
            ->when(filled($filters['branch_id'] ?? null), fn (Builder $query) => $query->where('branch_id', (int) $filters['branch_id']))
            ->when((bool) ($filters['usable'] ?? false), fn (Builder $query) => $query
                ->whereIn('status', [ClaimStatus::Approved, ClaimStatus::PartiallyApproved])
                ->where('approved_amount', '>', 0)
                ->whereDoesntHave('usedByClaim'))
            ->latest('id')
            ->limit(self::LIST_LIMIT)
            ->get();
    }

    /**
     * @param  array{prescription_id: int, amount: int}  $data
     */
    public function request(User $user, array $data): Claim
    {
        $amount = (int) $data['amount'];

        return DB::transaction(function () use ($user, $data, $amount): Claim {
            // Locking the exam keeps two simultaneous requests from both being created.
            $prescription = Prescription::query()
                ->where('subscriber_id', $user->subscriber_id)
                ->whereKey((int) $data['prescription_id'])
                ->lockForUpdate()
                ->first();

            if ($prescription === null || ! $user->canSeeBranch((int) $prescription->branch_id)) {
                $this->fail('prescription_id', 'The selected exam is invalid.');
            }

            if ($prescription->status !== PrescriptionStatus::Final) {
                $this->fail('prescription_id', 'Only a final prescription can be sent for prior approval.');
            }

            $customer = Customer::query()->with('currentInsurance')->whereKey($prescription->customer_id)->firstOrFail();

            if ($customer->currentInsurance === null || ! $customer->currentInsurance->isValid()) {
                $this->fail('prescription_id', 'Customer does not have a valid insurance policy.');
            }

            $remainingCap = $customer->remainingOpticalCap();
            if ($remainingCap !== null && $amount > $remainingCap) {
                $this->fail('amount', 'Amount exceeds remaining optical cap ('.$remainingCap.' halalas).');
            }

            $hasOpenRequest = Claim::query()
                ->where('type', ClaimType::Preauthorization)
                ->where('prescription_id', $prescription->id)
                ->whereIn('status', [ClaimStatus::Draft, ClaimStatus::Submitted])
                ->exists();

            if ($hasOpenRequest) {
                $this->fail('prescription_id', 'This exam already has an open prior approval request.');
            }

            $claim = Claim::query()->create([
                'uuid' => (string) Str::uuid(),
                'subscriber_id' => $user->subscriber_id,
                'branch_id' => $prescription->branch_id,
                'customer_id' => $customer->id,
                'insurer_id' => $customer->currentInsurance->insurer_id,
                'prescription_id' => $prescription->id,
                'number' => $this->sequenceService->nextSubscriberNumber((int) $user->subscriber_id, SequenceType::Claim, $this->sequenceService->formatClaimNumber(...), Claim::class),
                'type' => ClaimType::Preauthorization,
                'status' => ClaimStatus::Draft,
                'source' => ClaimSource::Draft,
                'amount' => $amount,
                'created_by' => $user->id,
            ]);

            $this->auditLogger->record($user, 'insurance.preauth_request', $claim, null, [
                'prescription_id' => $prescription->id,
                'amount' => $amount,
            ]);

            return $this->loadForResponse($claim);
        });
    }

    /**
     * Records the insurer's answer by hand, for requests the gateway did not answer finally.
     *
     * @param  array{decision: string, approved_amount?: int|null, reference?: string|null, note?: string|null}  $data
     */
    public function recordResponse(User $user, Claim $claim, array $data): Claim
    {
        if ((int) $claim->subscriber_id !== (int) $user->subscriber_id
            || $claim->type !== ClaimType::Preauthorization
            || ! $user->canSeeBranch((int) $claim->branch_id)) {
            abort(404);
        }

        return DB::transaction(function () use ($user, $claim, $data): Claim {
            $locked = Claim::query()->whereKey($claim->id)->lockForUpdate()->firstOrFail();

            if ($locked->status->isTerminal()) {
                $this->fail('claim', 'This prior approval request has already been answered.');
            }

            $isApproved = $data['decision'] === 'approved';
            $approvedAmount = $isApproved ? (int) $data['approved_amount'] : 0;

            if ($approvedAmount > (int) $locked->amount) {
                $this->fail('approved_amount', 'Approved amount cannot exceed the requested amount.');
            }

            $previous = ['status' => $locked->status->value, 'gateway_ref' => $locked->gateway_ref];

            $locked->forceFill([
                'status' => match (true) {
                    ! $isApproved => ClaimStatus::Rejected,
                    $approvedAmount < (int) $locked->amount => ClaimStatus::PartiallyApproved,
                    default => ClaimStatus::Approved,
                },
                'source' => ClaimSource::Manual,
                'approved_amount' => $approvedAmount,
                'gateway_ref' => filled($data['reference'] ?? null) ? (string) $data['reference'] : $locked->gateway_ref,
                'rejection_reason' => $isApproved ? null : (string) $data['note'],
                'submitted_at' => $locked->submitted_at ?? now(),
                'decided_at' => now(),
            ])->save();

            $this->auditLogger->record($user, 'insurance.preauth_response', $locked, $previous, [
                'status' => $locked->status->value,
                'approved_amount' => $approvedAmount,
                'gateway_ref' => $locked->gateway_ref,
            ]);

            return $this->loadForResponse($locked);
        });
    }

    /**
     * The approval an insured sale is made on. Must run inside the sale transaction: the row lock is what
     * keeps one approval from covering two invoices.
     */
    public function lockForSale(Customer $customer, int $branchId, ?int $prescriptionId, ?int $preauthId, int $insuranceShare): Claim
    {
        if ($preauthId === null) {
            $this->fail('preauth_id', 'An approved prior approval is required for insurance sales.');
        }

        $preauth = Claim::query()
            ->where('subscriber_id', $customer->subscriber_id)
            ->where('type', ClaimType::Preauthorization)
            ->whereKey($preauthId)
            ->lockForUpdate()
            ->first();

        if ($preauth === null || (int) $preauth->customer_id !== (int) $customer->id) {
            $this->fail('preauth_id', 'The prior approval does not belong to this customer.');
        }

        if ((int) $preauth->branch_id !== $branchId) {
            $this->fail('preauth_id', 'The prior approval belongs to another branch.');
        }

        if ($prescriptionId === null || (int) $preauth->prescription_id !== $prescriptionId) {
            $this->fail('preauth_id', 'The prior approval belongs to another exam.');
        }

        if (! in_array($preauth->status, [ClaimStatus::Approved, ClaimStatus::PartiallyApproved], true)) {
            $this->fail('preauth_id', 'The prior approval has not been approved.');
        }

        if ($preauth->insurer_id !== $customer->currentInsurance?->insurer_id) {
            $this->fail('preauth_id', 'The prior approval was issued by another insurer.');
        }

        if ($preauth->usedByClaim()->exists()) {
            $this->fail('preauth_id', 'The prior approval has already been used.');
        }

        if ($insuranceShare > (int) $preauth->approved_amount) {
            $this->fail('insurance_share', 'Insurance share exceeds the approved amount ('.(int) $preauth->approved_amount.' halalas).');
        }

        return $preauth;
    }

    private function loadForResponse(Claim $claim): Claim
    {
        return $claim->load(['customer', 'insurer', 'branch', 'usedByClaim.invoice']);
    }

    /**
     * @throws ValidationException
     */
    private function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => [$message]]);
    }
}

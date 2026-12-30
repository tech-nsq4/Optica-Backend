<?php

namespace App\Services\Subscriber;

use App\Enums\Subscriber\AppointmentStatus;
use App\Enums\Subscriber\PrescriptionStatus;
use App\Enums\Subscriber\PrescriptionType;
use App\Models\Subscriber\Appointment;
use App\Models\Subscriber\Branch;
use App\Models\Subscriber\Customer;
use App\Models\Subscriber\Order;
use App\Models\Subscriber\Prescription;
use App\Models\Subscriber\Subscriber;
use App\Models\User;
use App\Support\BusinessTime;
use App\Support\PhoneNormalizer;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PrescriptionService
{
    public function __construct(private FollowUpService $followUpService) {}

    /**
     * @param  array{
     *     q?: string|null,
     *     period?: string|null,
     *     examiner_id?: int|null,
     *     type?: string|null,
     *     status?: string|null,
     *     branch_id?: int|null,
     *     per_page?: int|null
     * }  $filters
     * @return array{
     *     paginator: LengthAwarePaginator<int, Prescription>,
     *     kpis: array{today: int, today_final: int, today_draft: int, month: int, conversion_pct: int, waiting: int}
     * }
     */
    public function list(User $user, array $filters = []): array
    {
        $subscriber = $this->subscriberOrFail($user);

        $query = Prescription::query()
            ->with(['customer', 'examiner', 'branch', 'order'])
            ->where('subscriber_id', $subscriber->id)
            ->orderByDesc('examined_at')
            ->orderByDesc('id');

        $this->applyBranchScope($query, $user, $filters['branch_id'] ?? null);
        $this->applyFilters($query, $filters);

        /** @var LengthAwarePaginator<int, Prescription> $paginator */
        $paginator = $query->paginate((int) ($filters['per_page'] ?? 25));

        return [
            'paginator' => $paginator,
            'kpis' => $this->kpis($subscriber, $user),
        ];
    }

    /**
     * @param  array{customer_id?: int|null, appointment_id?: int|null}  $filters
     * @return array<string, mixed>
     */
    public function createContext(User $user, array $filters = []): array
    {
        $subscriber = $this->subscriberOrFail($user);
        $appointment = null;
        $customer = null;

        if (filled($filters['appointment_id'] ?? null)) {
            $appointment = Appointment::query()
                ->with(['customer', 'examiner', 'branch'])
                ->where('subscriber_id', $subscriber->id)
                ->whereKey((int) $filters['appointment_id'])
                ->first();

            if ($appointment === null) {
                throw ValidationException::withMessages([
                    'appointment_id' => ['Appointment not found.'],
                ]);
            }

            $this->assertAppointmentVisible($user, $appointment);
            $customer = $appointment->customer;
        } elseif (filled($filters['customer_id'] ?? null)) {
            $customer = $this->customerOrFail($subscriber, (int) $filters['customer_id']);
        }

        $previous = null;
        if ($customer !== null) {
            $previous = Prescription::query()
                ->where('subscriber_id', $subscriber->id)
                ->where('customer_id', $customer->id)
                ->where('status', PrescriptionStatus::Final->value)
                ->orderByDesc('examined_at')
                ->orderByDesc('id')
                ->first();
        }

        $examiners = User::query()
            ->where('subscriber_id', $subscriber->id)
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'title']);

        return [
            'customer' => $customer,
            'appointment' => $appointment,
            'previous' => $previous,
            'examiners' => $examiners,
            'defaults' => [
                'examiner_id' => $appointment?->examiner_id ?? $user->id,
                'branch_id' => $appointment?->branch_id ?? $user->workingBranchId(),
                'type' => PrescriptionType::Distance->value,
                'examined_at' => now(BusinessTime::TIMEZONE)->toDateString(),
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(User $user, array $data): Prescription
    {
        $subscriber = $this->subscriberOrFail($user);
        $customer = $this->customerOrFail($subscriber, (int) $data['customer_id']);
        $examiner = $this->examinerOrFail($subscriber, (int) ($data['examiner_id'] ?? $user->id));
        $branchId = $this->resolveBranchId($user, $data['branch_id'] ?? null);

        if ($branchId === null) {
            throw ValidationException::withMessages([
                'branch_id' => ['Branch is required.'],
            ]);
        }

        $this->assertBranchOwned($subscriber, $branchId);
        $appointment = $this->resolveAppointment($subscriber, $user, $data['appointment_id'] ?? null, $customer->id);
        $status = PrescriptionStatus::from((string) ($data['status'] ?? PrescriptionStatus::Final->value));
        $type = PrescriptionType::from((string) $data['type']);

        return DB::transaction(function () use ($subscriber, $branchId, $customer, $examiner, $appointment, $status, $type, $data, $user): Prescription {
            $prescription = Prescription::query()->create($this->attributesFromInput(
                subscriberId: $subscriber->id,
                branchId: $branchId,
                customerId: $customer->id,
                examinerId: $examiner->id,
                appointmentId: $appointment?->id,
                type: $type,
                status: $status,
                data: $data,
            ));

            if ($appointment !== null && $status === PrescriptionStatus::Final) {
                $appointment->forceFill([
                    'status' => AppointmentStatus::Done,
                ])->save();
            }

            $this->followUpService->ensureForPrescription($prescription);

            return $this->findForSubscriber($user, $prescription);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateDraft(User $user, Prescription $prescription, array $data): Prescription
    {
        $prescription = $this->findForSubscriber($user, $prescription);

        if ($prescription->status !== PrescriptionStatus::Draft) {
            throw ValidationException::withMessages([
                'status' => ['Only draft prescriptions can be updated. Amend finals instead.'],
            ]);
        }

        $subscriber = $this->subscriberOrFail($user);

        return DB::transaction(function () use ($user, $subscriber, $prescription, $data): Prescription {
            $status = isset($data['status'])
                ? PrescriptionStatus::from((string) $data['status'])
                : $prescription->status;
            $type = isset($data['type'])
                ? PrescriptionType::from((string) $data['type'])
                : $prescription->type;
            $examinerId = isset($data['examiner_id'])
                ? $this->examinerOrFail($subscriber, (int) $data['examiner_id'])->id
                : (int) $prescription->examiner_id;

            $prescription->fill($this->attributesFromInput(
                subscriberId: (int) $prescription->subscriber_id,
                branchId: (int) $prescription->branch_id,
                customerId: (int) $prescription->customer_id,
                examinerId: $examinerId,
                appointmentId: $prescription->appointment_id,
                type: $type,
                status: $status,
                data: $data,
                keepExisting: $prescription,
            ));
            $prescription->save();

            if ($status === PrescriptionStatus::Final && $prescription->appointment_id !== null) {
                Appointment::query()
                    ->whereKey($prescription->appointment_id)
                    ->update(['status' => AppointmentStatus::Done->value]);
            }

            $this->followUpService->ensureForPrescription($prescription);

            return $this->findForSubscriber($user, $prescription->fresh());
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function amend(User $user, Prescription $prescription, array $data): Prescription
    {
        $original = $this->findForSubscriber($user, $prescription);

        if ($original->status !== PrescriptionStatus::Final) {
            throw ValidationException::withMessages([
                'prescription' => ['Only final prescriptions can be amended.'],
            ]);
        }

        $subscriber = $this->subscriberOrFail($user);
        $examiner = $this->examinerOrFail($subscriber, (int) ($data['examiner_id'] ?? $user->id));
        $status = PrescriptionStatus::from((string) ($data['status'] ?? PrescriptionStatus::Final->value));
        $type = PrescriptionType::from((string) ($data['type'] ?? $original->type->value));

        $merged = $this->mergeWithOriginal($original, $data);

        return DB::transaction(function () use ($user, $subscriber, $original, $examiner, $status, $type, $merged, $data): Prescription {
            $copy = Prescription::query()->create(array_merge(
                $this->attributesFromInput(
                    subscriberId: $subscriber->id,
                    branchId: (int) $original->branch_id,
                    customerId: (int) $original->customer_id,
                    examinerId: $examiner->id,
                    appointmentId: $original->appointment_id,
                    type: $type,
                    status: $status,
                    data: $merged,
                ),
                [
                    'amended_from_id' => $original->id,
                    'amend_reason' => (string) $data['amend_reason'],
                ],
            ));

            $this->followUpService->ensureForPrescription($copy);

            return $this->findForSubscriber($user, $copy);
        });
    }

    public function findForSubscriber(User $user, Prescription $prescription): Prescription
    {
        $this->assertOwns($user, $prescription);

        $loaded = $prescription->load(['customer', 'examiner', 'branch', 'order', 'appointment', 'amendedFrom']);
        $previous = $this->previousFinal($loaded);
        if ($previous !== null) {
            $previous->loadMissing('examiner');
        }
        $loaded->setRelation('previousPrescription', $previous);

        return $loaded;
    }

    private function previousFinal(Prescription $prescription): ?Prescription
    {
        return Prescription::query()
            ->where('subscriber_id', $prescription->subscriber_id)
            ->where('customer_id', $prescription->customer_id)
            ->where('status', PrescriptionStatus::Final->value)
            ->whereKeyNot($prescription->id)
            ->where(function (Builder $query) use ($prescription): void {
                if ($prescription->examined_at !== null) {
                    $query->where('examined_at', '<', $prescription->examined_at)
                        ->orWhere(function (Builder $inner) use ($prescription): void {
                            $inner->where('examined_at', $prescription->examined_at)
                                ->where('id', '<', $prescription->id);
                        });
                } else {
                    $query->where('id', '<', $prescription->id);
                }
            })
            ->orderByDesc('examined_at')
            ->orderByDesc('id')
            ->first();
    }

    /**
     * @return array{today: int, today_final: int, today_draft: int, month: int, conversion_pct: int, waiting: int}
     */
    private function kpis(Subscriber $subscriber, User $user): array
    {
        $today = now(BusinessTime::TIMEZONE);

        $base = Prescription::query()->where('subscriber_id', $subscriber->id);
        $this->applyBranchScope($base, $user, null);

        $todayQuery = (clone $base)->whereBetween('examined_at', BusinessTime::day($today));
        $todayCount = (clone $todayQuery)->count();
        $todayFinal = (clone $todayQuery)->where('status', PrescriptionStatus::Final->value)->count();
        $todayDraft = (clone $todayQuery)->where('status', PrescriptionStatus::Draft->value)->count();
        $monthCount = (clone $base)->where('examined_at', '>=', BusinessTime::dayStart($today->copy()->startOfMonth()))->count();

        $finalIds = (clone $base)
            ->where('status', PrescriptionStatus::Final->value)
            ->where('examined_at', '>=', BusinessTime::dayStart($today->copy()->subDays(30)))
            ->pluck('id');

        $finals = $finalIds->count();
        $converted = $finals > 0
            ? Order::query()
                ->whereIn('prescription_id', $finalIds)
                ->whereNotNull('prescription_id')
                ->pluck('prescription_id')
                ->unique()
                ->count()
            : 0;

        $waitingQuery = Appointment::query()
            ->where('subscriber_id', $subscriber->id)
            ->where('status', AppointmentStatus::Arrived->value)
            ->whereDate('starts_at', $today);

        if ($user->visibleBranchIds() !== null) {
            $waitingQuery->whereIn('branch_id', $user->visibleBranchIds());
        }

        return [
            'today' => $todayCount,
            'today_final' => $todayFinal,
            'today_draft' => $todayDraft,
            'month' => $monthCount,
            'conversion_pct' => $finals > 0 ? (int) round(($converted / $finals) * 100) : 0,
            'waiting' => $waitingQuery->count(),
        ];
    }

    /**
     * @param  Builder<Prescription>  $query
     * @param  array{
     *     q?: string|null,
     *     period?: string|null,
     *     examiner_id?: int|null,
     *     type?: string|null,
     *     status?: string|null
     * }  $filters
     */
    private function applyFilters(Builder $query, array $filters): void
    {
        if (filled($filters['q'] ?? null)) {
            $q = trim((string) $filters['q']);
            $phone = PhoneNormalizer::saudiMobile($q);

            $query->whereHas('customer', function (Builder $customerQuery) use ($q, $phone): void {
                $customerQuery->where('name', 'like', '%'.$q.'%');
                if ($phone !== null) {
                    $customerQuery->orWhere('phone', 'like', '%'.$phone.'%');
                }
            });
        }

        $period = (string) ($filters['period'] ?? 'all');
        if ($period === 'today') {
            $query->whereBetween('examined_at', BusinessTime::day(now(BusinessTime::TIMEZONE)));
        } elseif ($period === 'week') {
            $query->where('examined_at', '>=', BusinessTime::dayStart(now(BusinessTime::TIMEZONE)->startOfWeek(Carbon::SATURDAY)));
        } elseif ($period === 'month') {
            $query->where('examined_at', '>=', BusinessTime::dayStart(now(BusinessTime::TIMEZONE)->startOfMonth()));
        }

        if (filled($filters['examiner_id'] ?? null)) {
            $query->where('examiner_id', (int) $filters['examiner_id']);
        }

        if (filled($filters['customer_id'] ?? null)) {
            $query->where('customer_id', (int) $filters['customer_id']);
        }

        if (filled($filters['type'] ?? null)) {
            $query->where('type', (string) $filters['type']);
        }

        if (filled($filters['status'] ?? null)) {
            $query->where('status', (string) $filters['status']);
        }
    }

    /**
     * @param  Builder<Prescription>  $query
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

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function attributesFromInput(
        int $subscriberId,
        int $branchId,
        int $customerId,
        int $examinerId,
        ?int $appointmentId,
        PrescriptionType $type,
        PrescriptionStatus $status,
        array $data,
        ?Prescription $keepExisting = null,
    ): array {
        $fields = [
            'od_sph', 'od_cyl', 'od_axis', 'od_add', 'od_prism', 'od_base', 'od_va',
            'os_sph', 'os_cyl', 'os_axis', 'os_add', 'os_prism', 'os_base', 'os_va',
            'pd_far', 'pd_near', 'pd_od', 'pd_os',
            'iop_od', 'iop_os', 'k_readings', 'cl_bc', 'cl_dia', 'cl_brand', 'notes',
        ];

        $attrs = [
            'subscriber_id' => $subscriberId,
            'branch_id' => $branchId,
            'customer_id' => $customerId,
            'examiner_id' => $examinerId,
            'appointment_id' => $appointmentId,
            'type' => $type,
            'status' => $status,
            'examined_at' => filled($data['examined_at'] ?? null)
                ? Carbon::parse((string) $data['examined_at'])
                : ($keepExisting?->examined_at ?? now()),
        ];

        foreach ($fields as $field) {
            if (array_key_exists($field, $data)) {
                $attrs[$field] = $data[$field];
            } elseif ($keepExisting !== null) {
                $attrs[$field] = $keepExisting->{$field};
            } else {
                $attrs[$field] = $data[$field] ?? null;
            }
        }

        $explicitNeedsGlasses = array_key_exists('needs_glasses', $data)
            ? (bool) $data['needs_glasses']
            : ($keepExisting !== null ? (bool) $keepExisting->needs_glasses : null);

        $attrs['needs_glasses'] = $this->followUpService->resolveNeedsGlasses(
            $type,
            array_merge($keepExisting?->toArray() ?? [], $data),
            $explicitNeedsGlasses,
        );

        return $attrs;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function mergeWithOriginal(Prescription $original, array $data): array
    {
        $fields = [
            'type', 'status', 'examined_at',
            'od_sph', 'od_cyl', 'od_axis', 'od_add', 'od_prism', 'od_base', 'od_va',
            'os_sph', 'os_cyl', 'os_axis', 'os_add', 'os_prism', 'os_base', 'os_va',
            'pd_far', 'pd_near', 'pd_od', 'pd_os',
            'iop_od', 'iop_os', 'k_readings', 'cl_bc', 'cl_dia', 'cl_brand', 'notes',
        ];

        $merged = [];
        foreach ($fields as $field) {
            $merged[$field] = array_key_exists($field, $data)
                ? $data[$field]
                : ($field === 'type' || $field === 'status'
                    ? $original->{$field}?->value
                    : $original->{$field});
        }

        return $merged;
    }

    private function resolveAppointment(
        Subscriber $subscriber,
        User $user,
        mixed $appointmentId,
        int $customerId,
    ): ?Appointment {
        if (! filled($appointmentId)) {
            return null;
        }

        $appointment = Appointment::query()
            ->where('subscriber_id', $subscriber->id)
            ->whereKey((int) $appointmentId)
            ->first();

        if ($appointment === null || (int) $appointment->customer_id !== $customerId) {
            throw ValidationException::withMessages([
                'appointment_id' => ['Appointment not found for this customer.'],
            ]);
        }

        $this->assertAppointmentVisible($user, $appointment);

        return $appointment;
    }

    private function resolveBranchId(User $user, mixed $requested): ?int
    {
        if (filled($requested)) {
            return (int) $requested;
        }

        return $user->workingBranchId() !== null ? (int) $user->workingBranchId() : null;
    }

    private function assertBranchOwned(Subscriber $subscriber, int $branchId): void
    {
        $exists = Branch::query()
            ->where('subscriber_id', $subscriber->id)
            ->whereKey($branchId)
            ->exists();

        if (! $exists) {
            throw ValidationException::withMessages([
                'branch_id' => ['Branch not found.'],
            ]);
        }
    }

    private function customerOrFail(Subscriber $subscriber, int $customerId): Customer
    {
        $customer = Customer::query()
            ->where('subscriber_id', $subscriber->id)
            ->whereKey($customerId)
            ->whereNull('archived_at')
            ->first();

        if ($customer === null) {
            throw ValidationException::withMessages([
                'customer_id' => ['Customer not found.'],
            ]);
        }

        return $customer;
    }

    private function examinerOrFail(Subscriber $subscriber, int $examinerId): User
    {
        $examiner = User::query()
            ->where('subscriber_id', $subscriber->id)
            ->whereKey($examinerId)
            ->where('is_active', true)
            ->first();

        if ($examiner === null) {
            throw ValidationException::withMessages([
                'examiner_id' => ['Examiner not found.'],
            ]);
        }

        return $examiner;
    }

    private function assertAppointmentVisible(User $user, Appointment $appointment): void
    {
        if (! $user->canSeeBranch((int) $appointment->branch_id)) {
            abort(404);
        }
    }

    private function assertOwns(User $user, Prescription $prescription): void
    {
        $subscriber = $this->subscriberOrFail($user);

        if ((int) $prescription->subscriber_id !== (int) $subscriber->id) {
            abort(404);
        }

        if (! $user->canSeeBranch((int) $prescription->branch_id)) {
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

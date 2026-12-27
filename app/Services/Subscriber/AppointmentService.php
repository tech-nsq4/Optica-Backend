<?php

namespace App\Services\Subscriber;

use App\Enums\Subscriber\AppointmentStatus;
use App\Enums\Subscriber\AppointmentType;
use App\Models\Subscriber\Appointment;
use App\Models\Subscriber\Branch;
use App\Models\Subscriber\Customer;
use App\Models\Subscriber\Order;
use App\Models\Subscriber\StaffSchedule;
use App\Models\Subscriber\Subscriber;
use App\Models\User;
use App\Support\BusinessTime;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AppointmentService
{
    /**
     * @param  array{
     *     date?: string|null,
     *     view?: string|null,
     *     branch_id?: int|null,
     *     examiner_id?: int|null
     * }  $filters
     * @return array{
     *     date: string,
     *     view: string,
     *     from: string,
     *     to: string,
     *     branch: Branch|null,
     *     examiners: list<array<string, mixed>>,
     *     appointments: Collection<int, Appointment>,
     *     count: int
     * }
     */
    public function dayBoard(User $user, array $filters = []): array
    {
        $subscriber = $this->subscriberOrFail($user);
        $view = (string) ($filters['view'] ?? 'day');
        $date = Carbon::parse((string) ($filters['date'] ?? now(BusinessTime::TIMEZONE)->toDateString()))->startOfDay();

        if ($view === 'week') {
            $from = $date->copy()->startOfWeek(Carbon::SATURDAY);
            $to = $from->copy()->endOfWeek(Carbon::FRIDAY);
        } else {
            $from = $date->copy()->startOfDay();
            $to = $date->copy()->endOfDay();
        }

        $branchId = $this->resolveBranchId($user, $filters['branch_id'] ?? null);
        $branch = $branchId !== null
            ? Branch::query()->where('subscriber_id', $subscriber->id)->whereKey($branchId)->first()
            : null;

        $examinerIds = StaffSchedule::query()
            ->where('subscriber_id', $subscriber->id)
            ->when($branchId !== null, fn (Builder $query) => $query->where('branch_id', $branchId))
            ->when(filled($filters['examiner_id'] ?? null), fn (Builder $query) => $query->where('examiner_id', (int) $filters['examiner_id']))
            ->pluck('examiner_id')
            ->unique()
            ->values();

        $appointments = Appointment::query()
            ->with(['customer', 'examiner', 'branch', 'order'])
            ->where('subscriber_id', $subscriber->id)
            ->whereBetween('starts_at', [$from, $to])
            ->where('status', '!=', AppointmentStatus::Cancelled->value)
            ->when($branchId !== null, fn (Builder $query) => $query->where('branch_id', $branchId))
            ->when(filled($filters['examiner_id'] ?? null), fn (Builder $query) => $query->where('examiner_id', (int) $filters['examiner_id']))
            ->orderBy('starts_at')
            ->get();

        if ($examinerIds->isEmpty()) {
            $examinerIds = $appointments->pluck('examiner_id')->unique()->values();
        }

        $examiners = User::query()
            ->where('subscriber_id', $subscriber->id)
            ->whereIn('id', $examinerIds)
            ->orderBy('name')
            ->get();

        $schedules = StaffSchedule::query()
            ->where('subscriber_id', $subscriber->id)
            ->when($branchId !== null, fn (Builder $query) => $query->where('branch_id', $branchId))
            ->whereIn('examiner_id', $examiners->modelKeys())
            ->get()
            ->groupBy('examiner_id');

        $dayOfWeek = (int) $date->dayOfWeek;

        $examinerColumns = $examiners->map(function (User $examiner) use ($appointments, $schedules, $dayOfWeek): array {
            $schedule = ($schedules->get($examiner->id) ?? collect())
                ->firstWhere('day_of_week', $dayOfWeek);

            return [
                'id' => $examiner->id,
                'name' => $examiner->name,
                'title' => $examiner->title,
                'schedule' => $schedule === null ? null : [
                    'from' => substr((string) $schedule->starts_at, 0, 5),
                    'to' => substr((string) $schedule->ends_at, 0, 5),
                ],
                'appointments' => $appointments
                    ->where('examiner_id', $examiner->id)
                    ->values()
                    ->all(),
            ];
        })->values()->all();

        return [
            'date' => $date->toDateString(),
            'view' => $view,
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'branch' => $branch,
            'examiners' => $examinerColumns,
            'appointments' => $appointments,
            'count' => $appointments->count(),
        ];
    }

    /**
     * @param  array{
     *     examiner_id: int,
     *     date: string,
     *     type?: string|null,
     *     branch_id?: int|null,
     *     duration_min?: int|null
     * }  $filters
     * @return array{
     *     date: string,
     *     examiner_id: int,
     *     duration_min: int,
     *     schedule: array{from: string, to: string}|null,
     *     slots: list<array{starts_at: string, available: bool}>
     * }
     */
    public function slots(User $user, array $filters): array
    {
        $subscriber = $this->subscriberOrFail($user);
        $examiner = $this->examinerOrFail($subscriber, (int) $filters['examiner_id']);
        $branchId = $this->resolveBranchId($user, $filters['branch_id'] ?? null) ?? (int) $user->workingBranchId();
        $date = Carbon::parse((string) $filters['date'])->startOfDay();
        $type = filled($filters['type'] ?? null)
            ? AppointmentType::from((string) $filters['type'])
            : AppointmentType::Exam;
        $duration = (int) ($filters['duration_min'] ?? $type->defaultDurationMin());

        $schedule = StaffSchedule::query()
            ->where('subscriber_id', $subscriber->id)
            ->where('examiner_id', $examiner->id)
            ->where('day_of_week', (int) $date->dayOfWeek)
            ->when($branchId !== null, fn (Builder $query) => $query->where('branch_id', $branchId))
            ->first();

        if ($schedule === null) {
            return [
                'date' => $date->toDateString(),
                'examiner_id' => $examiner->id,
                'duration_min' => $duration,
                'schedule' => null,
                'slots' => [],
            ];
        }

        $from = Carbon::parse($date->toDateString().' '.$schedule->starts_at);
        $to = Carbon::parse($date->toDateString().' '.$schedule->ends_at);
        $step = 15;

        $existing = Appointment::query()
            ->where('examiner_id', $examiner->id)
            ->whereDate('starts_at', $date->toDateString())
            ->where('status', '!=', AppointmentStatus::Cancelled->value)
            ->get(['id', 'starts_at', 'duration_min']);

        $slots = [];
        for ($cursor = $from->copy(); $cursor->copy()->addMinutes($duration)->lte($to); $cursor->addMinutes($step)) {
            $slotEnd = $cursor->copy()->addMinutes($duration);
            $available = ! $existing->contains(function (Appointment $appointment) use ($cursor, $slotEnd): bool {
                return $appointment->starts_at->lt($slotEnd) && $appointment->endsAt()->gt($cursor);
            });

            $slots[] = [
                'starts_at' => $cursor->toIso8601String(),
                'available' => $available,
            ];
        }

        return [
            'date' => $date->toDateString(),
            'examiner_id' => $examiner->id,
            'duration_min' => $duration,
            'schedule' => [
                'from' => $from->format('H:i'),
                'to' => $to->format('H:i'),
            ],
            'slots' => $slots,
        ];
    }

    /**
     * @param  array{
     *     customer_id: int,
     *     examiner_id: int,
     *     branch_id?: int|null,
     *     type: string,
     *     starts_at: string,
     *     duration_min?: int|null,
     *     order_id?: int|null,
     *     send_reminder?: bool|null,
     *     notes?: string|null
     * }  $data
     */
    public function create(User $user, array $data): Appointment
    {
        $subscriber = $this->subscriberOrFail($user);
        $customer = $this->customerOrFail($subscriber, (int) $data['customer_id']);
        $examiner = $this->examinerOrFail($subscriber, (int) $data['examiner_id']);
        $branchId = $this->resolveBranchId($user, $data['branch_id'] ?? null) ?? (int) $user->workingBranchId();

        if ($branchId === null || $branchId === 0) {
            throw ValidationException::withMessages([
                'branch_id' => ['Branch is required.'],
            ]);
        }

        $this->assertBranchOwned($subscriber, $branchId);

        $type = AppointmentType::from((string) $data['type']);
        $duration = (int) ($data['duration_min'] ?? $type->defaultDurationMin());
        $startsAt = Carbon::parse((string) $data['starts_at'])->seconds(0);
        $orderId = null;

        if (filled($data['order_id'] ?? null)) {
            $order = Order::query()
                ->where('subscriber_id', $subscriber->id)
                ->whereKey((int) $data['order_id'])
                ->first();

            if ($order === null) {
                throw ValidationException::withMessages([
                    'order_id' => ['Order not found.'],
                ]);
            }

            $orderId = $order->id;
        }

        return DB::transaction(function () use ($subscriber, $branchId, $customer, $examiner, $type, $startsAt, $duration, $orderId, $data): Appointment {
            $this->assertWithinSchedule($subscriber->id, $branchId, $examiner->id, $startsAt, $duration);
            $this->assertNoOverlap($examiner->id, $startsAt, $duration);

            $appointment = Appointment::query()->create([
                'subscriber_id' => $subscriber->id,
                'branch_id' => $branchId,
                'customer_id' => $customer->id,
                'examiner_id' => $examiner->id,
                'type' => $type,
                'starts_at' => $startsAt,
                'duration_min' => $duration,
                'status' => AppointmentStatus::Booked,
                'order_id' => $orderId,
                'send_reminder' => (bool) ($data['send_reminder'] ?? true),
                'notes' => filled($data['notes'] ?? null) ? (string) $data['notes'] : null,
            ]);

            return $appointment->load(['customer', 'examiner', 'branch', 'order']);
        });
    }

    /**
     * @param  array{
     *     status?: string|null,
     *     starts_at?: string|null,
     *     notes?: string|null,
     *     send_reminder?: bool|null
     * }  $data
     */
    public function update(User $user, Appointment $appointment, array $data): Appointment
    {
        $appointment = $this->findForSubscriber($user, $appointment);

        return DB::transaction(function () use ($appointment, $data): Appointment {
            $locked = Appointment::query()->whereKey($appointment->id)->lockForUpdate()->firstOrFail();

            if (array_key_exists('starts_at', $data) && filled($data['starts_at'])) {
                $startsAt = Carbon::parse((string) $data['starts_at'])->seconds(0);
                $this->assertWithinSchedule(
                    (int) $locked->subscriber_id,
                    (int) $locked->branch_id,
                    (int) $locked->examiner_id,
                    $startsAt,
                    (int) $locked->duration_min,
                );
                $this->assertNoOverlap(
                    (int) $locked->examiner_id,
                    $startsAt,
                    (int) $locked->duration_min,
                    (int) $locked->id,
                );
                $locked->starts_at = $startsAt;
            }

            if (array_key_exists('status', $data) && filled($data['status'])) {
                $locked->status = AppointmentStatus::from((string) $data['status']);
            }

            if (array_key_exists('notes', $data)) {
                $locked->notes = filled($data['notes']) ? (string) $data['notes'] : null;
            }

            if (array_key_exists('send_reminder', $data)) {
                $locked->send_reminder = (bool) $data['send_reminder'];
            }

            $locked->save();

            return $locked->load(['customer', 'examiner', 'branch', 'order']);
        });
    }

    public function findForSubscriber(User $user, Appointment $appointment): Appointment
    {
        $this->assertOwns($user, $appointment);

        return $appointment->load(['customer', 'examiner', 'branch', 'order']);
    }

    private function assertWithinSchedule(
        int $subscriberId,
        int $branchId,
        int $examinerId,
        Carbon $startsAt,
        int $durationMin,
    ): void {
        $dayOfWeek = (int) $startsAt->dayOfWeek;

        $schedule = StaffSchedule::query()
            ->where('subscriber_id', $subscriberId)
            ->where('branch_id', $branchId)
            ->where('examiner_id', $examinerId)
            ->where('day_of_week', $dayOfWeek)
            ->first();

        if ($schedule === null) {
            $scheduledDays = StaffSchedule::query()
                ->where('subscriber_id', $subscriberId)
                ->where('branch_id', $branchId)
                ->where('examiner_id', $examinerId)
                ->orderBy('day_of_week')
                ->pluck('day_of_week')
                ->map(fn ($day): string => $this->dayOfWeekLabel((int) $day))
                ->values()
                ->all();

            $requestedDay = $this->dayOfWeekLabel($dayOfWeek);
            $available = $scheduledDays === []
                ? 'none'
                : implode(', ', $scheduledDays);

            throw ValidationException::withMessages([
                'starts_at' => ["Examiner is not scheduled on {$requestedDay}. Available days: {$available}."],
            ]);
        }

        $windowStart = Carbon::parse($startsAt->toDateString().' '.$schedule->starts_at);
        $windowEnd = Carbon::parse($startsAt->toDateString().' '.$schedule->ends_at);
        $endsAt = $startsAt->copy()->addMinutes($durationMin);

        if ($startsAt->lt($windowStart) || $endsAt->gt($windowEnd)) {
            throw ValidationException::withMessages([
                'starts_at' => ['Selected time is outside examiner working hours.'],
            ]);
        }
    }

    private function assertNoOverlap(int $examinerId, Carbon $startsAt, int $durationMin, ?int $ignoreId = null): void
    {
        $endsAt = $startsAt->copy()->addMinutes($durationMin);

        $candidates = Appointment::query()
            ->where('examiner_id', $examinerId)
            ->where('status', '!=', AppointmentStatus::Cancelled->value)
            ->when($ignoreId !== null, fn (Builder $query) => $query->whereKeyNot($ignoreId))
            ->whereDate('starts_at', $startsAt->toDateString())
            ->lockForUpdate()
            ->get();

        $overlap = $candidates->contains(
            fn (Appointment $appointment): bool => $appointment->starts_at->lt($endsAt) && $appointment->endsAt()->gt($startsAt)
        );

        if ($overlap) {
            throw ValidationException::withMessages([
                'starts_at' => ['This examiner already has an appointment overlapping this time.'],
            ]);
        }
    }

    private function resolveBranchId(User $user, mixed $requested): ?int
    {
        if (filled($requested)) {
            return (int) $requested;
        }

        return $user->workingBranchId();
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

    private function assertOwns(User $user, Appointment $appointment): void
    {
        $subscriber = $this->subscriberOrFail($user);

        if ((int) $appointment->subscriber_id !== (int) $subscriber->id) {
            abort(404);
        }

        if (! $user->canSeeBranch((int) $appointment->branch_id)) {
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

    private function dayOfWeekLabel(int $dayOfWeek): string
    {
        return match ($dayOfWeek) {
            0 => 'Sunday',
            1 => 'Monday',
            2 => 'Tuesday',
            3 => 'Wednesday',
            4 => 'Thursday',
            5 => 'Friday',
            6 => 'Saturday',
            default => (string) $dayOfWeek,
        };
    }
}

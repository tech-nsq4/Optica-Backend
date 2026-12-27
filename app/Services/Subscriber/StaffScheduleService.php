<?php

namespace App\Services\Subscriber;

use App\Models\Subscriber\Branch;
use App\Models\Subscriber\StaffSchedule;
use App\Models\Subscriber\Subscriber;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\ValidationException;

class StaffScheduleService
{
    /**
     * @param  array{branch_id?: int|null, examiner_id?: int|null}  $filters
     * @return Collection<int, StaffSchedule>
     */
    public function list(User $user, array $filters = []): Collection
    {
        $subscriber = $this->subscriberOrFail($user);
        $branchIds = $user->scopedBranchIds(filled($filters['branch_id'] ?? null) ? (int) $filters['branch_id'] : null);

        return StaffSchedule::query()
            ->with(['branch', 'examiner'])
            ->where('subscriber_id', $subscriber->id)
            ->when($branchIds !== null, fn ($q) => $q->whereIn('branch_id', $branchIds))
            ->when(filled($filters['examiner_id'] ?? null), fn ($q) => $q->where('examiner_id', (int) $filters['examiner_id']))
            ->orderBy('examiner_id')
            ->orderBy('day_of_week')
            ->orderBy('starts_at')
            ->get();
    }

    /**
     * @param  array{branch_id: int, examiner_id: int, day_of_week: int, starts_at: string, ends_at: string}  $data
     */
    public function create(User $user, array $data): StaffSchedule
    {
        $subscriber = $this->subscriberOrFail($user);
        $this->assertBranchOwned($subscriber, (int) $data['branch_id']);
        $this->assertExaminerOwned($subscriber, (int) $data['examiner_id']);
        $this->assertTimeWindow((string) $data['starts_at'], (string) $data['ends_at']);

        $exists = StaffSchedule::query()
            ->where('examiner_id', (int) $data['examiner_id'])
            ->where('branch_id', (int) $data['branch_id'])
            ->where('day_of_week', (int) $data['day_of_week'])
            ->exists();

        if ($exists) {
            throw ValidationException::withMessages([
                'day_of_week' => ['A schedule already exists for this examiner, branch, and day.'],
            ]);
        }

        return StaffSchedule::query()->create([
            'subscriber_id' => $subscriber->id,
            'branch_id' => (int) $data['branch_id'],
            'examiner_id' => (int) $data['examiner_id'],
            'day_of_week' => (int) $data['day_of_week'],
            'starts_at' => $data['starts_at'],
            'ends_at' => $data['ends_at'],
        ])->load(['branch', 'examiner']);
    }

    /**
     * @param  array{branch_id?: int, examiner_id?: int, day_of_week?: int, starts_at?: string, ends_at?: string}  $data
     */
    public function update(User $user, StaffSchedule $schedule, array $data): StaffSchedule
    {
        $this->assertOwns($user, $schedule);
        $subscriber = $this->subscriberOrFail($user);

        $branchId = (int) ($data['branch_id'] ?? $schedule->branch_id);
        $examinerId = (int) ($data['examiner_id'] ?? $schedule->examiner_id);
        $day = (int) ($data['day_of_week'] ?? $schedule->day_of_week);
        $starts = (string) ($data['starts_at'] ?? $schedule->starts_at);
        $ends = (string) ($data['ends_at'] ?? $schedule->ends_at);

        $this->assertBranchOwned($subscriber, $branchId);
        $this->assertExaminerOwned($subscriber, $examinerId);
        $this->assertTimeWindow($starts, $ends);

        $duplicate = StaffSchedule::query()
            ->where('examiner_id', $examinerId)
            ->where('branch_id', $branchId)
            ->where('day_of_week', $day)
            ->whereKeyNot($schedule->id)
            ->exists();

        if ($duplicate) {
            throw ValidationException::withMessages([
                'day_of_week' => ['A schedule already exists for this examiner, branch, and day.'],
            ]);
        }

        $schedule->forceFill([
            'branch_id' => $branchId,
            'examiner_id' => $examinerId,
            'day_of_week' => $day,
            'starts_at' => $starts,
            'ends_at' => $ends,
        ])->save();

        return $schedule->fresh(['branch', 'examiner']) ?? $schedule;
    }

    public function delete(User $user, StaffSchedule $schedule): void
    {
        $this->assertOwns($user, $schedule);
        $schedule->delete();
    }

    private function assertTimeWindow(string $startsAt, string $endsAt): void
    {
        if ($endsAt <= $startsAt) {
            throw ValidationException::withMessages([
                'ends_at' => ['End time must be after start time.'],
            ]);
        }
    }

    private function assertOwns(User $user, StaffSchedule $schedule): void
    {
        $subscriber = $this->subscriberOrFail($user);
        if ((int) $schedule->subscriber_id !== (int) $subscriber->id) {
            abort(404);
        }
    }

    private function assertBranchOwned(Subscriber $subscriber, int $branchId): void
    {
        if (! Branch::query()->where('subscriber_id', $subscriber->id)->whereKey($branchId)->exists()) {
            throw ValidationException::withMessages([
                'branch_id' => ['The selected branch is invalid.'],
            ]);
        }
    }

    private function assertExaminerOwned(Subscriber $subscriber, int $examinerId): void
    {
        if (! User::query()->where('subscriber_id', $subscriber->id)->whereKey($examinerId)->where('is_active', true)->exists()) {
            throw ValidationException::withMessages([
                'examiner_id' => ['The selected examiner is invalid.'],
            ]);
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

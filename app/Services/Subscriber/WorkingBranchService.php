<?php

namespace App\Services\Subscriber;

use App\Models\Subscriber\Branch;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

class WorkingBranchService
{
    private const TIMEZONE = 'Asia/Riyadh';

    /**
     * @return array{
     *     all_branches: bool,
     *     is_system_admin: bool,
     *     requires_selection: bool,
     *     date: string,
     *     working_branch: array{id: int, code: string|null, name: string}|null,
     *     branches: list<array{id: int, code: string|null, name: string}>
     * }
     */
    public function state(User $user): array
    {
        $branches = $this->availableBranches($user);
        $workingBranchId = $user->workingBranchId();
        $workingBranch = $workingBranchId !== null
            ? $branches->firstWhere('id', $workingBranchId)
            : null;

        return [
            'all_branches' => $user->hasAllBranchAccess(),
            'is_system_admin' => $user->isSystemAdmin(),
            'requires_selection' => $user->requiresWorkingBranchSelection(),
            'date' => now(self::TIMEZONE)->toDateString(),
            'working_branch' => $workingBranch !== null ? $this->branchPayload($workingBranch) : null,
            'branches' => $branches->map(fn (Branch $branch): array => $this->branchPayload($branch))->values()->all(),
        ];
    }

    /**
     * Pick the branch the user works in for today (Asia/Riyadh); it can be changed again the same day.
     *
     * @return array{
     *     all_branches: bool,
     *     is_system_admin: bool,
     *     requires_selection: bool,
     *     date: string,
     *     working_branch: array{id: int, code: string|null, name: string}|null,
     *     branches: list<array{id: int, code: string|null, name: string}>
     * }
     */
    public function select(User $user, int $branchId): array
    {
        $allowed = $this->availableBranches($user)->pluck('id')->map(fn (mixed $id): int => (int) $id)->all();

        if (! in_array($branchId, $allowed, true)) {
            throw ValidationException::withMessages([
                'branch_id' => ['You do not have access to this branch.'],
            ]);
        }

        $user->forceFill([
            'working_branch_id' => $branchId,
            'working_branch_date' => now(self::TIMEZONE)->toDateString(),
        ])->save();

        return $this->state($user->refresh());
    }

    /**
     * @return Collection<int, Branch>
     */
    private function availableBranches(User $user): Collection
    {
        $query = Branch::query()
            ->where('subscriber_id', $user->subscriber_id)
            ->where('is_active', true)
            ->orderBy('code')
            ->orderBy('id');

        if (! $user->hasAllBranchAccess()) {
            $query->whereKey($user->assignedBranchIds());
        }

        return $query->get(['id', 'code', 'name']);
    }

    /**
     * @return array{id: int, code: string|null, name: string}
     */
    private function branchPayload(Branch $branch): array
    {
        return [
            'id' => (int) $branch->id,
            'code' => $branch->code,
            'name' => (string) $branch->name,
        ];
    }
}

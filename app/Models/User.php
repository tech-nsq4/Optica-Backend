<?php

namespace App\Models;

use App\Enums\Shared\SubscriberStatus;
use App\Models\Subscriber\Branch;
use App\Models\Subscriber\Role;
use App\Models\Subscriber\Subscriber;
use App\Models\Subscriber\UserPermissionOverride;
use App\Support\Subscriber\SubscriberPermissionChecker;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

#[Fillable([
    'subscriber_id',
    'name',
    'phone',
    'username',
    'email',
    'password',
    'role_id',
    'all_branches',
    'is_system_admin',
    'commission_rate',
    'salary',
    'default_branch_id',
    'title',
    'employee_no',
    'national_id',
    'must_change_password',
    'is_active',
    'login_hours',
    'last_login_at',
])]
#[Hidden([
    'password',
    'remember_token',
])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'all_branches' => 'boolean',
            'is_system_admin' => 'boolean',
            'commission_rate' => 'decimal:2',
            'salary' => 'integer',
            'must_change_password' => 'boolean',
            'is_active' => 'boolean',
            'login_hours' => 'array',
            'last_login_at' => 'datetime',
            'working_branch_date' => 'date:Y-m-d',
        ];
    }

    protected static function newFactory(): UserFactory
    {
        return UserFactory::new();
    }

    /**
     * @return BelongsTo<Subscriber, $this>
     */
    public function subscriber(): BelongsTo
    {
        return $this->belongsTo(Subscriber::class);
    }

    /**
     * @return BelongsTo<Role, $this>
     */
    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    /**
     * @return BelongsTo<Branch, $this>
     */
    public function defaultBranch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'default_branch_id');
    }

    /**
     * @return BelongsToMany<Branch, $this>
     */
    public function branches(): BelongsToMany
    {
        return $this->belongsToMany(Branch::class, 'branch_user')->withTimestamps();
    }

    /**
     * @return HasMany<UserPermissionOverride, $this>
     */
    public function permissionOverrides(): HasMany
    {
        return $this->hasMany(UserPermissionOverride::class);
    }

    /**
     * @return BelongsTo<Branch, $this>
     */
    public function workingBranch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'working_branch_id');
    }

    public function isActive(): bool
    {
        return $this->is_active === true;
    }

    public function isOwner(): bool
    {
        return $this->role?->key === 'owner';
    }

    /**
     * Owners and "all branches" staff work across every branch without picking a branch of the day.
     */
    public function hasAllBranchAccess(): bool
    {
        return $this->all_branches === true || $this->isOwner();
    }

    /**
     * Branch ids a branch-restricted user may work in, read fresh so revoked access applies immediately.
     *
     * @return list<int>
     */
    public function assignedBranchIds(): array
    {
        $branchIds = $this->branches()
            ->where('branches.is_active', true)
            ->pluck('branches.id')
            ->map(fn (mixed $id): int => (int) $id)
            ->all();

        if ($branchIds === [] && $this->default_branch_id !== null) {
            $branchIds = [(int) $this->default_branch_id];
        }

        return array_values(array_unique($branchIds));
    }

    /**
     * The branch whose data this user works on right now.
     *
     * Restricted users get today's selection (Asia/Riyadh) or their only branch; null means they must pick one.
     * All-branch users fall back to their default branch.
     */
    public function workingBranchId(): ?int
    {
        $selectedToday = $this->working_branch_id !== null
            && $this->working_branch_date?->toDateString() === now('Asia/Riyadh')->toDateString();

        if ($this->hasAllBranchAccess()) {
            if ($selectedToday) {
                return (int) $this->working_branch_id;
            }

            return $this->default_branch_id !== null ? (int) $this->default_branch_id : null;
        }

        $assigned = $this->assignedBranchIds();

        if ($selectedToday && in_array((int) $this->working_branch_id, $assigned, true)) {
            return (int) $this->working_branch_id;
        }

        if ($this->isSystemAdmin() && $assigned !== []) {
            return in_array((int) $this->default_branch_id, $assigned, true)
                ? (int) $this->default_branch_id
                : $assigned[0];
        }

        if (count($assigned) === 1) {
            return $assigned[0];
        }

        return null;
    }

    /**
     * System admins see the operations of every branch assigned to them at once, without a branch of the day.
     */
    public function isSystemAdmin(): bool
    {
        return $this->is_system_admin === true;
    }

    public function requiresWorkingBranchSelection(): bool
    {
        return ! $this->hasAllBranchAccess()
            && ! $this->isSystemAdmin()
            && $this->workingBranchId() === null;
    }

    /**
     * Branch ids whose operations this user may see; null means every branch of the shop.
     *
     * @return list<int>|null
     */
    public function visibleBranchIds(): ?array
    {
        if ($this->hasAllBranchAccess()) {
            return null;
        }

        if ($this->isSystemAdmin()) {
            return $this->assignedBranchIds();
        }

        $workingBranchId = $this->workingBranchId();

        return $workingBranchId !== null ? [$workingBranchId] : [];
    }

    public function canSeeBranch(?int $branchId): bool
    {
        if ($branchId === null) {
            return false;
        }

        $visible = $this->visibleBranchIds();

        return $visible === null || in_array($branchId, $visible, true);
    }

    /**
     * Narrow an optional requested branch to the branches this user may see.
     *
     * @return list<int>|null null means no branch filter (all branches of the shop)
     */
    public function scopedBranchIds(?int $requestedBranchId): ?array
    {
        if ($requestedBranchId !== null) {
            return $this->canSeeBranch($requestedBranchId) ? [$requestedBranchId] : [];
        }

        return $this->visibleBranchIds();
    }

    public function subscriberAllowsLogin(): bool
    {
        $subscriber = $this->subscriber;

        if ($subscriber === null || $subscriber->status === null) {
            return false;
        }

        return ! in_array($subscriber->status, [
            SubscriberStatus::Suspended,
            SubscriberStatus::Cancelled,
        ], true);
    }

    public function hasPermission(string $permission): bool
    {
        return app(SubscriberPermissionChecker::class)->allows($this, $permission);
    }

    /**
     * @return list<string>
     */
    public function effectivePermissions(): array
    {
        return app(SubscriberPermissionChecker::class)->effectivePermissions($this);
    }
}

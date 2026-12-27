<?php

namespace App\Models\Admin;

use App\Enums\Admin\AdminPermission;
use App\Enums\Admin\AdminRole;
use App\Support\Admin\AdminRoleMatrix;
use Database\Factories\Admin\AdminFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

#[Fillable([
    'name',
    'email',
    'password',
    'role',
    'two_factor_secret',
    'two_factor_confirmed_at',
    'two_factor_required',
    'is_active',
    'last_login_at',
])]
#[Hidden([
    'password',
    'two_factor_secret',
])]
class Admin extends Authenticatable
{
    /** @use HasFactory<AdminFactory> */
    use HasApiTokens, HasFactory, Notifiable, SoftDeletes;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'two_factor_secret' => 'encrypted',
            'two_factor_confirmed_at' => 'datetime',
            'two_factor_required' => 'boolean',
            'last_login_at' => 'datetime',
            'is_active' => 'boolean',
            'role' => AdminRole::class,
        ];
    }

    protected static function newFactory(): AdminFactory
    {
        return AdminFactory::new();
    }

    public function isActive(): bool
    {
        return $this->is_active === true;
    }

    public function isProtected(): bool
    {
        return $this->role?->isProtected() === true;
    }

    public function hasTwoFactorEnabled(): bool
    {
        return $this->two_factor_confirmed_at !== null;
    }

    public function hasPermission(AdminPermission $permission, bool $write = false): bool
    {
        if ($this->role === null) {
            return false;
        }

        return app(AdminRoleMatrix::class)->roleCan($this->role, $permission, $write);
    }

    /**
     * @return list<string>
     */
    public function permissionKeys(): array
    {
        if ($this->role === null) {
            return [];
        }

        $matrix = app(AdminRoleMatrix::class);

        return collect(AdminPermission::cases())
            ->filter(fn (AdminPermission $permission): bool => $matrix->roleCan($this->role, $permission))
            ->map(fn (AdminPermission $permission): string => $permission->value)
            ->values()
            ->all();
    }

    public function membershipStatus(): string
    {
        if (! $this->isActive()) {
            return 'suspended';
        }

        if ($this->last_login_at === null) {
            return 'invited';
        }

        return 'active';
    }

    public function twoFactorStatus(): string
    {
        if ($this->hasTwoFactorEnabled()) {
            return 'enabled';
        }

        if ($this->two_factor_required) {
            return 'pending';
        }

        return 'disabled';
    }
}

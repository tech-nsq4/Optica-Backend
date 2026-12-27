<?php

namespace App\Actions\Admin;

use App\Enums\Admin\AdminPermission;
use App\Models\Admin\Admin;
use App\Models\Admin\PlatformAuditLog;
use App\Models\Subscriber\Role;
use App\Models\Subscriber\Subscriber;
use App\Models\User;
use App\Services\Subscriber\AuditLogger;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\NewAccessToken;

class ImpersonateSubscriberAction
{
    public function __construct(private AuditLogger $auditLogger) {}

    /**
     * @param  array{reason: string, mode?: string|null}  $data
     * @return array{
     *     token: string,
     *     token_type: string,
     *     mode: string,
     *     expires_at: string,
     *     user: User,
     *     subscriber: Subscriber
     * }
     */
    public function handle(
        Subscriber $subscriber,
        array $data,
        Admin $admin,
        ?string $ipAddress = null,
        ?string $userAgent = null,
    ): array {
        $mode = (string) ($data['mode'] ?? 'read');
        if (! in_array($mode, ['read', 'full'], true)) {
            throw ValidationException::withMessages([
                'mode' => ['Mode must be read or full.'],
            ]);
        }

        $permission = $mode === 'full'
            ? AdminPermission::SubscribersImpersonateFull
            : AdminPermission::SubscribersImpersonateRead;

        if (! $admin->hasPermission($permission)) {
            throw ValidationException::withMessages([
                'mode' => ['You do not have permission to impersonate in this mode.'],
            ]);
        }

        $reason = trim((string) $data['reason']);
        if ($reason === '') {
            throw ValidationException::withMessages([
                'reason' => ['A reason is required for support impersonation.'],
            ]);
        }

        $user = $this->resolveImpersonationUser($subscriber);

        $expiresAt = now()->addMinutes(30);
        /** @var NewAccessToken $accessToken */
        $accessToken = $user->createToken(
            'admin-impersonation',
            ['subscriber', 'impersonation:'.$mode],
            $expiresAt,
        );

        PlatformAuditLog::query()->create([
            'admin_id' => $admin->id,
            'action' => 'admin.subscriber.impersonated',
            'ip_address' => $ipAddress,
            'user_agent' => $userAgent,
            'meta' => [
                'subscriber_id' => $subscriber->id,
                'user_id' => $user->id,
                'mode' => $mode,
                'reason' => $reason,
                'expires_at' => $expiresAt->toIso8601String(),
            ],
            'created_at' => now(),
        ]);

        $this->auditLogger->record(
            $user,
            'admin.impersonation_started',
            $subscriber,
            null,
            [
                'admin_id' => $admin->id,
                'admin_name' => $admin->name,
                'mode' => $mode,
                'reason' => $reason,
            ],
            $ipAddress,
        );

        return [
            'token' => $accessToken->plainTextToken,
            'token_type' => 'Bearer',
            'mode' => $mode,
            'expires_at' => $expiresAt->toIso8601String(),
            'user' => $user,
            'subscriber' => $subscriber,
        ];
    }

    private function resolveImpersonationUser(Subscriber $subscriber): User
    {
        $ownerRoleId = Role::query()
            ->where('subscriber_id', $subscriber->id)
            ->where('key', 'owner')
            ->value('id');

        $user = User::query()
            ->where('subscriber_id', $subscriber->id)
            ->where('is_active', true)
            ->when($ownerRoleId !== null, fn ($query) => $query->where('role_id', $ownerRoleId))
            ->orderBy('id')
            ->first();

        if ($user === null && filled($subscriber->owner_phone)) {
            $user = User::query()
                ->where('subscriber_id', $subscriber->id)
                ->where('phone', $subscriber->owner_phone)
                ->where('is_active', true)
                ->first();
        }

        if ($user === null) {
            $user = User::query()
                ->where('subscriber_id', $subscriber->id)
                ->where('is_active', true)
                ->orderBy('id')
                ->first();
        }

        if ($user === null) {
            throw ValidationException::withMessages([
                'subscriber' => ['No active shop user is available to impersonate.'],
            ]);
        }

        return $user;
    }
}

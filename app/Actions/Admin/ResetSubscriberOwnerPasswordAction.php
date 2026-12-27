<?php

namespace App\Actions\Admin;

use App\Models\Admin\Admin;
use App\Models\Admin\PlatformAuditLog;
use App\Models\Subscriber\Role;
use App\Models\Subscriber\Subscriber;
use App\Models\User;
use App\Services\Subscriber\SubscriberAuthService;
use Illuminate\Validation\ValidationException;

class ResetSubscriberOwnerPasswordAction
{
    public function __construct(private SubscriberAuthService $subscriberAuthService) {}

    /**
     * @param  array{verification_note?: string|null}  $data
     * @return array{sent: bool, expires_at: string|null, owner: array{id: int, name: string, phone: string}}
     */
    public function handle(
        Subscriber $subscriber,
        array $data,
        Admin $admin,
        ?string $ipAddress = null,
        ?string $userAgent = null,
    ): array {
        $owner = $this->resolveOwnerUser($subscriber);

        $result = $this->subscriberAuthService->requestPasswordOtp(
            $owner->phone,
            $subscriber->slug,
        );

        PlatformAuditLog::query()->create([
            'admin_id' => $admin->id,
            'action' => 'admin.subscriber.owner_password_reset_sent',
            'ip_address' => $ipAddress,
            'user_agent' => $userAgent,
            'meta' => [
                'subscriber_id' => $subscriber->id,
                'user_id' => $owner->id,
                'verification_note' => $data['verification_note'] ?? null,
            ],
            'created_at' => now(),
        ]);

        return [
            'sent' => (bool) ($result['sent'] ?? true),
            'expires_at' => $result['expires_at'] ?? null,
            'owner' => [
                'id' => $owner->id,
                'name' => $owner->name,
                'phone' => $owner->phone,
            ],
        ];
    }

    private function resolveOwnerUser(Subscriber $subscriber): User
    {
        $ownerRoleId = Role::query()
            ->where('subscriber_id', $subscriber->id)
            ->where('key', 'owner')
            ->value('id');

        $user = null;

        if ($ownerRoleId !== null) {
            $user = User::query()
                ->where('subscriber_id', $subscriber->id)
                ->where('role_id', $ownerRoleId)
                ->where('is_active', true)
                ->orderBy('id')
                ->first();
        }

        if ($user === null && filled($subscriber->owner_phone)) {
            $user = User::query()
                ->where('subscriber_id', $subscriber->id)
                ->where('phone', $subscriber->owner_phone)
                ->where('is_active', true)
                ->first();
        }

        if ($user === null) {
            throw ValidationException::withMessages([
                'owner' => ['Owner user account was not found for this shop.'],
            ]);
        }

        return $user;
    }
}

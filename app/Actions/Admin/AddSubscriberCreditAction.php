<?php

namespace App\Actions\Admin;

use App\Models\Admin\Admin;
use App\Models\Admin\PlatformAuditLog;
use App\Models\Admin\PlatformCredit;
use App\Models\Subscriber\Subscriber;
use Illuminate\Validation\ValidationException;

class AddSubscriberCreditAction
{
    /**
     * @param  array{amount: int, reason?: string|null}  $data
     */
    public function handle(
        Subscriber $subscriber,
        array $data,
        Admin $admin,
        ?string $ipAddress = null,
        ?string $userAgent = null,
    ): PlatformCredit {
        $amount = (int) $data['amount'];

        if ($amount < 1) {
            throw ValidationException::withMessages([
                'amount' => ['Credit amount must be at least 1 halala.'],
            ]);
        }

        $credit = PlatformCredit::query()->create([
            'subscriber_id' => $subscriber->id,
            'amount' => $amount,
            'reason' => filled($data['reason'] ?? null) ? (string) $data['reason'] : null,
            'created_by_admin_id' => $admin->id,
        ]);

        PlatformAuditLog::query()->create([
            'admin_id' => $admin->id,
            'action' => 'admin.subscriber.credit_added',
            'ip_address' => $ipAddress,
            'user_agent' => $userAgent,
            'meta' => [
                'subscriber_id' => $subscriber->id,
                'credit_id' => $credit->id,
                'amount' => $credit->amount,
                'reason' => $credit->reason,
            ],
            'created_at' => now(),
        ]);

        return $credit->load('createdByAdmin');
    }
}

<?php

namespace App\Services\Subscriber;

use App\Models\Subscriber\AuditLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Request;

class AuditLogger
{
    /**
     * @param  array<string, mixed>|null  $before
     * @param  array<string, mixed>|null  $after
     */
    public function record(
        User $user,
        string $action,
        ?Model $subject = null,
        ?array $before = null,
        ?array $after = null,
        ?string $ip = null,
    ): AuditLog {
        $subscriberId = (int) $user->subscriber_id;

        return AuditLog::query()->create([
            'subscriber_id' => $subscriberId,
            'user_id' => $user->id,
            'action' => $action,
            'subject_type' => $subject?->getMorphClass(),
            'subject_id' => $subject?->getKey(),
            'before' => $before,
            'after' => $after,
            'ip' => $ip ?? Request::ip(),
            'created_at' => now(),
        ]);
    }
}

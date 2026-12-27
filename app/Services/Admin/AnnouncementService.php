<?php

namespace App\Services\Admin;

use App\Models\Admin\Admin;
use App\Models\Admin\Announcement;
use App\Models\Admin\PlatformAuditLog;
use Illuminate\Database\Eloquent\Collection;

class AnnouncementService
{
    /**
     * @return Collection<int, Announcement>
     */
    public function list(): Collection
    {
        return Announcement::query()
            ->orderByDesc('published_at')
            ->orderByDesc('id')
            ->get();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(
        array $data,
        Admin $admin,
        ?string $ipAddress = null,
        ?string $userAgent = null,
    ): Announcement {
        $announcement = Announcement::query()->create([
            'message' => $data['message'],
            'type' => $data['type'],
            'starts_on' => $data['starts_on'],
            'ends_on' => $data['ends_on'],
            'published_at' => now(),
            'created_by_admin_id' => $admin->id,
        ]);

        PlatformAuditLog::query()->create([
            'admin_id' => $admin->id,
            'action' => 'admin.announcement.published',
            'ip_address' => $ipAddress,
            'user_agent' => $userAgent,
            'meta' => [
                'announcement_id' => $announcement->id,
                'type' => $announcement->type->value,
            ],
            'created_at' => now(),
        ]);

        return $announcement;
    }
}

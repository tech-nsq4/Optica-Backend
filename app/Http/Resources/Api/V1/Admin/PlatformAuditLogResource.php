<?php

namespace App\Http\Resources\Api\V1\Admin;

use App\Models\Admin\PlatformAuditLog;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin PlatformAuditLog
 */
class PlatformAuditLogResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'action' => $this->action,
            'ip_address' => $this->ip_address,
            'meta' => $this->meta,
            'admin' => $this->whenLoaded('admin', fn (): ?array => $this->admin === null ? null : [
                'id' => $this->admin->id,
                'name' => $this->admin->name,
                'email' => $this->admin->email,
            ]),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}

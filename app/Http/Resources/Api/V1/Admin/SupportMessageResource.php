<?php

namespace App\Http\Resources\Api\V1\Admin;

use App\Enums\Admin\SupportMessageAuthorType;
use App\Models\Admin\SupportMessage;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin SupportMessage
 */
class SupportMessageResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $authorName = match ($this->author_type) {
            SupportMessageAuthorType::PlatformUser => $this->authorAdmin?->name,
            SupportMessageAuthorType::TenantUser => $this->authorUser?->name,
            default => null,
        };

        return [
            'id' => $this->id,
            'author_type' => $this->author_type?->value,
            'author' => [
                'id' => $this->author_type === SupportMessageAuthorType::PlatformUser
                    ? $this->author_admin_id
                    : $this->author_user_id,
                'name' => $authorName,
            ],
            'body' => $this->body,
            'attachments' => $this->attachments,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}

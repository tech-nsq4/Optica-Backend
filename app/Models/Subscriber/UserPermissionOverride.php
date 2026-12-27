<?php

namespace App\Models\Subscriber;

use App\Models\User;
use Database\Factories\Subscriber\UserPermissionOverrideFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'user_id',
    'permission',
    'effect',
])]
class UserPermissionOverride extends Model
{
    /** @use HasFactory<UserPermissionOverrideFactory> */
    use HasFactory;

    protected static function newFactory(): UserPermissionOverrideFactory
    {
        return UserPermissionOverrideFactory::new();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}

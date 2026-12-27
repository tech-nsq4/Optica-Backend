<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\Subscriber\RoleService;
use App\Support\Api\ApiResponse;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureSubscriber
{
    public function __construct(private RoleService $roleService) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof User) {
            return ApiResponse::error('Unauthenticated.', 401);
        }

        if (! $user->isActive()) {
            $user->currentAccessToken()?->delete();

            return ApiResponse::error('Your account is suspended. Contact your shop manager.', 403);
        }

        if ($user->role_id === null) {
            $this->roleService->ensureUserAccess($user);
        }

        return $next($request);
    }
}

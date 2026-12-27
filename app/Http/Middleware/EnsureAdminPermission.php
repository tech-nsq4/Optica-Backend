<?php

namespace App\Http\Middleware;

use App\Enums\Admin\AdminPermission;
use App\Models\Admin\Admin;
use App\Support\Api\ApiResponse;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureAdminPermission
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next, string $permission, string $mode = 'access'): Response
    {
        $user = $request->user();

        if (! $user instanceof Admin) {
            return ApiResponse::error('Unauthenticated.', 401);
        }

        $adminPermission = AdminPermission::tryFrom($permission);

        if ($adminPermission === null) {
            return ApiResponse::error('Unknown permission.', 500);
        }

        $write = $mode === 'write';

        if (! $user->hasPermission($adminPermission, $write)) {
            return ApiResponse::error('You do not have permission to perform this action.', 403);
        }

        return $next($request);
    }
}

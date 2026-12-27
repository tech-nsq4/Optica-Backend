<?php

namespace App\Http\Middleware;

use App\Models\Admin\Admin;
use App\Support\Api\ApiResponse;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureAdmin
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof Admin) {
            return ApiResponse::error('Unauthenticated.', 401);
        }

        if (! $user->isActive()) {
            $user->currentAccessToken()?->delete();

            return ApiResponse::error('This admin account is inactive.', 403);
        }

        return $next($request);
    }
}

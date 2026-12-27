<?php

namespace App\Http\Middleware;

use App\Enums\Shared\SubscriberStatus;
use App\Models\User;
use App\Support\Api\ApiResponse;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureSubscriberIsActive
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof User) {
            return ApiResponse::error('Unauthenticated.', 401);
        }

        $subscriber = $user->subscriber;

        if ($subscriber === null) {
            return ApiResponse::error('Subscriber context is missing.', 403);
        }

        if (in_array($subscriber->status, [SubscriberStatus::Suspended, SubscriberStatus::Cancelled], true)) {
            return ApiResponse::error('This shop account is inactive.', 403);
        }

        return $next($request);
    }
}

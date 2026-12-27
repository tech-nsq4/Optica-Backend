<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\Subscriber\WorkingBranchService;
use App\Support\Api\ApiResponse;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureWorkingBranch
{
    public function __construct(private WorkingBranchService $workingBranchService) {}

    /**
     * Branch-restricted staff only see and write data of today's working branch.
     *
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof User || $user->hasAllBranchAccess()) {
            return $next($request);
        }

        if ($user->requiresWorkingBranchSelection()) {
            return response()->json([
                'message' => 'Select your working branch for today.',
                'code' => 'branch_selection_required',
                'data' => ['branch_session' => $this->workingBranchService->state($user)],
            ], 409);
        }

        $visibleBranchIds = $user->visibleBranchIds() ?? [];

        if ($request->filled('branch_id') && ! in_array((int) $request->input('branch_id'), $visibleBranchIds, true)) {
            return ApiResponse::error('You do not have access to this branch.', 403);
        }

        foreach ($request->route()?->parameters() ?? [] as $parameter) {
            if ($parameter instanceof Model
                && array_key_exists('branch_id', $parameter->getAttributes())
                && $parameter->getAttribute('branch_id') !== null
                && ! in_array((int) $parameter->getAttribute('branch_id'), $visibleBranchIds, true)) {
                abort(404);
            }
        }

        if (! $request->filled('branch_id') && count($visibleBranchIds) === 1) {
            $request->merge(['branch_id' => $visibleBranchIds[0]]);
        }

        return $next($request);
    }
}

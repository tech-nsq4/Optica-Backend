<?php

namespace App\Http\Controllers\Api\V1\Subscriber\Dashboard;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Subscriber\Dashboard\DashboardSalesRequest;
use App\Models\User;
use App\Services\Subscriber\SubscriberDashboardService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function __construct(private SubscriberDashboardService $subscriberDashboardService) {}

    public function show(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $user->loadMissing(['subscriber', 'defaultBranch']);

        $branchId = $this->requestedBranchId($request);

        return ApiResponse::success(
            'Subscriber dashboard retrieved successfully.',
            $this->subscriberDashboardService->getDashboard($user, $branchId),
        );
    }

    public function sales(DashboardSalesRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $user->loadMissing(['subscriber', 'defaultBranch']);

        $branchId = $this->requestedBranchId($request);

        return ApiResponse::success(
            'Sales series retrieved successfully.',
            [
                'days' => (int) $request->validated('days'),
                'branch' => $branchId,
                'series' => $this->subscriberDashboardService->getSalesSeries(
                    user: $user,
                    days: (int) $request->validated('days'),
                    branchId: $branchId,
                ),
            ],
        );
    }

    /**
     * `branch_id` is the shared branch filter across subscriber APIs; `branch` is kept for older clients.
     */
    private function requestedBranchId(Request $request): ?int
    {
        foreach (['branch_id', 'branch'] as $key) {
            if ($request->filled($key)) {
                return $request->integer($key);
            }
        }

        return null;
    }
}

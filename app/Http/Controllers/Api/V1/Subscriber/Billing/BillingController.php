<?php

namespace App\Http\Controllers\Api\V1\Subscriber\Billing;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Subscriber\Billing\CancelSubscriptionRequest;
use App\Models\User;
use App\Services\Subscriber\BillingService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;

class BillingController extends Controller
{
    public function __construct(private BillingService $billingService) {}

    public function subscription(): JsonResponse
    {
        /** @var User $user */
        $user = request()->user();

        return ApiResponse::success(
            'Subscription retrieved successfully.',
            $this->billingService->show($user),
        );
    }

    public function cancel(CancelSubscriptionRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return ApiResponse::success(
            'Cancellation requested. Account stays active until the end of the paid period.',
            $this->billingService->cancel($user, $request->validated()),
        );
    }
}

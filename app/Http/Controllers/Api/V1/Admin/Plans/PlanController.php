<?php

namespace App\Http\Controllers\Api\V1\Admin\Plans;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Admin\Plans\StorePlanRequest;
use App\Http\Requests\Api\V1\Admin\Plans\UpdatePlanRequest;
use App\Http\Resources\Api\V1\Admin\PlanResource;
use App\Models\Shared\Plan;
use App\Services\Admin\PlanService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;

class PlanController extends Controller
{
    public function __construct(private PlanService $planService) {}

    public function index(): JsonResponse
    {
        $plans = $this->planService->list();

        return ApiResponse::success(
            'Plans retrieved successfully.',
            [
                'plans' => PlanResource::collection($plans)->resolve(),
            ],
        );
    }

    public function store(StorePlanRequest $request): JsonResponse
    {
        $plan = $this->planService->create($request->validated());

        return ApiResponse::success(
            'Plan created successfully.',
            ['plan' => (new PlanResource($plan))->resolve()],
            status: 201,
        );
    }

    public function show(Plan $plan): JsonResponse
    {
        $plan = $this->planService->show($plan);

        return ApiResponse::success(
            'Plan retrieved successfully.',
            ['plan' => (new PlanResource($plan))->resolve()],
        );
    }

    public function update(UpdatePlanRequest $request, Plan $plan): JsonResponse
    {
        $plan = $this->planService->update($plan, $request->validated());

        return ApiResponse::success(
            'Plan updated successfully. New price applies to new subscribers; existing subscriptions keep their current monthly amount.',
            ['plan' => (new PlanResource($plan))->resolve()],
        );
    }
}

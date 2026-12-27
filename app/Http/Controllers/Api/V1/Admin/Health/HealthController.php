<?php

namespace App\Http\Controllers\Api\V1\Admin\Health;

use App\Http\Controllers\Controller;
use App\Services\Admin\HealthService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;

class HealthController extends Controller
{
    public function __construct(private HealthService $healthService) {}

    public function show(): JsonResponse
    {
        return ApiResponse::success(
            'Health report retrieved successfully.',
            $this->healthService->report(),
        );
    }

    public function run(string $check): JsonResponse
    {
        return ApiResponse::success(
            'Health check completed successfully.',
            $this->healthService->run($check),
        );
    }
}

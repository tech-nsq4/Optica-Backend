<?php

namespace App\Http\Controllers\Api\V1\Admin\Dashboard;

use App\Http\Controllers\Controller;
use App\Services\Admin\AdminDashboardService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;

class DashboardController extends Controller
{
    public function __construct(private AdminDashboardService $adminDashboardService) {}

    public function show(): JsonResponse
    {
        return ApiResponse::success(
            'Admin dashboard retrieved successfully.',
            $this->adminDashboardService->getDashboard(),
        );
    }
}

<?php

namespace App\Http\Controllers\Api\V1\Subscriber\Insurers;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\Admin\InsurerResource;
use App\Services\Admin\InsurerService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;

class InsurerController extends Controller
{
    public function __construct(private InsurerService $insurerService) {}

    public function index(): JsonResponse
    {
        $insurers = $this->insurerService->list(['active_only' => true]);

        return ApiResponse::success(
            'Insurers retrieved successfully.',
            [
                'insurers' => InsurerResource::collection($insurers)->resolve(),
            ],
        );
    }
}



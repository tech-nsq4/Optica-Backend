<?php

namespace App\Http\Controllers\Api\V1\Subscriber\Pos;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Subscriber\Pos\IndexPosCustomerRequest;
use App\Http\Resources\Api\V1\Subscriber\PosCustomerResource;
use App\Models\User;
use App\Services\Subscriber\PosCatalogService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;

class PosCustomerController extends Controller
{
    public function __construct(private PosCatalogService $posCatalogService) {}

    public function index(IndexPosCustomerRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $customers = $this->posCatalogService->searchCustomers($user, $request->validated());

        return ApiResponse::success(
            'POS customers retrieved successfully.',
            ['customers' => PosCustomerResource::collection($customers)->resolve()],
        );
    }
}

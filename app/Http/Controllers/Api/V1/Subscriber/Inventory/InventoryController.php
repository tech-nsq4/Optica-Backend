<?php

namespace App\Http\Controllers\Api\V1\Subscriber\Inventory;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Subscriber\Inventory\IndexInventoryRequest;
use App\Http\Resources\Api\V1\Subscriber\ProductResource;
use App\Models\User;
use App\Services\Subscriber\InventoryService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;

class InventoryController extends Controller
{
    public function __construct(private InventoryService $inventoryService) {}

    public function index(IndexInventoryRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $result = $this->inventoryService->list($user, $request->validated());
        $paginator = $result['products'];

        return ApiResponse::success(
            'Inventory retrieved successfully.',
            [
                'summary' => $result['summary'],
                'branches' => $result['branches'],
                'products' => ProductResource::collection($paginator->getCollection())->resolve(),
            ],
            [
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
            ],
        );
    }
}

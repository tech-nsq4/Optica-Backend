<?php

namespace App\Http\Controllers\Api\V1\Subscriber\Pos;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Subscriber\Pos\IndexPosProductRequest;
use App\Http\Resources\Api\V1\Subscriber\PosProductResource;
use App\Models\User;
use App\Services\Subscriber\PosCatalogService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;

class PosProductController extends Controller
{
    public function __construct(private PosCatalogService $posCatalogService) {}

    public function index(IndexPosProductRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $products = $this->posCatalogService->searchProducts($user, $request->validated());

        return ApiResponse::success(
            'POS products retrieved successfully.',
            ['products' => PosProductResource::collection($products)->resolve()],
        );
    }
}

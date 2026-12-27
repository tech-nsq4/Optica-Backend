<?php

namespace App\Http\Controllers\Api\V1\Subscriber\Sales;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Subscriber\Sales\IndexSaleHoldRequest;
use App\Http\Requests\Api\V1\Subscriber\Sales\StoreSaleHoldRequest;
use App\Http\Resources\Api\V1\Subscriber\SaleHoldResource;
use App\Models\Subscriber\SaleHold;
use App\Models\User;
use App\Services\Subscriber\SaleHoldService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;

class SaleHoldController extends Controller
{
    public function __construct(private SaleHoldService $saleHoldService) {}

    public function index(IndexSaleHoldRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $holds = $this->saleHoldService->list($user, $request->validated());

        return ApiResponse::success(
            'Sale holds retrieved successfully.',
            ['holds' => SaleHoldResource::collection($holds)->resolve()],
        );
    }

    public function store(StoreSaleHoldRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $hold = $this->saleHoldService->create($user, $request->validated());

        return ApiResponse::success(
            'Sale hold created successfully.',
            ['hold' => (new SaleHoldResource($hold))->resolve()],
            status: 201,
        );
    }

    public function destroy(SaleHold $hold): JsonResponse
    {
        /** @var User $user */
        $user = request()->user();

        $this->saleHoldService->delete($user, $hold);

        return ApiResponse::success('Sale hold deleted successfully.');
    }
}

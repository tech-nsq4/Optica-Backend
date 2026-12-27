<?php

namespace App\Http\Controllers\Api\V1\Subscriber\Treasury;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Subscriber\Treasury\IndexCardSettlementRequest;
use App\Http\Requests\Api\V1\Subscriber\Treasury\StoreCardSettlementRequest;
use App\Http\Requests\Api\V1\Subscriber\Treasury\VoidCardSettlementRequest;
use App\Http\Resources\Api\V1\Subscriber\CardSettlementResource;
use App\Models\Subscriber\CardSettlement;
use App\Models\User;
use App\Services\Subscriber\CardSettlementService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;

class CardSettlementController extends Controller
{
    public function __construct(private CardSettlementService $cardSettlementService) {}

    public function index(IndexCardSettlementRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $result = $this->cardSettlementService->index($user, $request->validated());

        return ApiResponse::success('Card settlements retrieved successfully.', [
            'balances' => $result['balances'],
            'totals' => $result['totals'],
            'settlements' => CardSettlementResource::collection($result['settlements'])->resolve(),
        ]);
    }

    public function store(StoreCardSettlementRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $settlement = $this->cardSettlementService->create($user, $request->validated());

        return ApiResponse::success(
            'Card settlement recorded successfully.',
            ['settlement' => (new CardSettlementResource($settlement))->resolve()],
            status: 201,
        );
    }

    public function void(VoidCardSettlementRequest $request, CardSettlement $cardSettlement): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $settlement = $this->cardSettlementService->void($user, $cardSettlement, (string) $request->validated('reason'));

        return ApiResponse::success(
            'Card settlement voided successfully.',
            ['settlement' => (new CardSettlementResource($settlement))->resolve()],
        );
    }
}

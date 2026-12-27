<?php

namespace App\Http\Controllers\Api\V1\Subscriber\Inventory;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Subscriber\Inventory\StoreStockReceiptRequest;
use App\Http\Resources\Api\V1\Subscriber\StockReceiptResource;
use App\Models\Subscriber\StockReceipt;
use App\Models\User;
use App\Services\Subscriber\StockReceiptService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StockReceiptController extends Controller
{
    public function __construct(private StockReceiptService $stockReceiptService) {}

    public function store(StoreStockReceiptRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $receipt = $this->stockReceiptService->receive($user, $request->validated());

        return ApiResponse::success(
            'Stock received successfully.',
            ['receipt' => (new StockReceiptResource($receipt))->resolve()],
            status: 201,
        );
    }

    public function show(Request $request, StockReceipt $receipt): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $receipt = $this->stockReceiptService->findReceipt($user, $receipt);

        return ApiResponse::success(
            'Stock receipt retrieved successfully.',
            ['receipt' => (new StockReceiptResource($receipt))->resolve()],
        );
    }
}

<?php

namespace App\Http\Controllers\Api\V1\Subscriber\Inventory;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Subscriber\Inventory\StoreSupplierRequest;
use App\Http\Resources\Api\V1\Subscriber\SupplierResource;
use App\Models\User;
use App\Services\Subscriber\StockReceiptService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SupplierController extends Controller
{
    public function __construct(private StockReceiptService $stockReceiptService) {}

    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $activeOnly = ! $request->boolean('all');

        $suppliers = $this->stockReceiptService->listSuppliers($user, $activeOnly);

        return ApiResponse::success(
            'Suppliers retrieved successfully.',
            ['suppliers' => SupplierResource::collection($suppliers)->resolve()],
        );
    }

    public function store(StoreSupplierRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $supplier = $this->stockReceiptService->createSupplier($user, $request->validated());

        return ApiResponse::success(
            'Supplier created successfully.',
            ['supplier' => (new SupplierResource($supplier))->resolve()],
            status: 201,
        );
    }
}

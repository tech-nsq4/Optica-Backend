<?php

namespace App\Http\Controllers\Api\V1\Subscriber\Purchases;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Subscriber\Purchases\IndexPurchaseReturnRequest;
use App\Http\Requests\Api\V1\Subscriber\Purchases\StorePurchaseReturnRequest;
use App\Http\Resources\Api\V1\Subscriber\PurchaseInvoiceResource;
use App\Http\Resources\Api\V1\Subscriber\PurchaseReturnResource;
use App\Models\Subscriber\PurchaseInvoice;
use App\Models\Subscriber\PurchaseReturn;
use App\Models\User;
use App\Services\Subscriber\PurchaseReturnService;
use App\Services\Subscriber\PurchaseService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;

class PurchaseReturnController extends Controller
{
    public function __construct(
        private PurchaseReturnService $purchaseReturnService,
        private PurchaseService $purchaseService,
    ) {}

    public function index(IndexPurchaseReturnRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $paginator = $this->purchaseReturnService->list($user, $request->validated());

        return ApiResponse::success(
            'Purchase returns retrieved successfully.',
            ['returns' => PurchaseReturnResource::collection($paginator->getCollection())->resolve()],
            [
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
            ],
        );
    }

    public function show(PurchaseReturn $purchaseReturn): JsonResponse
    {
        /** @var User $user */
        $user = request()->user();

        return ApiResponse::success(
            'Purchase return retrieved successfully.',
            ['return' => (new PurchaseReturnResource($this->purchaseReturnService->find($user, $purchaseReturn)))->resolve()],
        );
    }

    public function store(StorePurchaseReturnRequest $request, PurchaseInvoice $purchase): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $purchaseReturn = $this->purchaseReturnService->create($user, $purchase, $request->validated());

        return ApiResponse::success(
            'Purchase return recorded successfully.',
            [
                'return' => (new PurchaseReturnResource($purchaseReturn))->resolve(),
                'purchase' => (new PurchaseInvoiceResource($this->purchaseService->find($user, $purchase->fresh() ?? $purchase)))->resolve(),
            ],
            status: 201,
        );
    }
}

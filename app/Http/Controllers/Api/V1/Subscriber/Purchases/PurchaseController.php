<?php

namespace App\Http\Controllers\Api\V1\Subscriber\Purchases;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Subscriber\Purchases\IndexPurchaseRequest;
use App\Http\Requests\Api\V1\Subscriber\Purchases\PayPurchaseRequest;
use App\Http\Requests\Api\V1\Subscriber\Purchases\StorePurchaseRequest;
use App\Http\Requests\Api\V1\Subscriber\Purchases\UpdatePurchaseRequest;
use App\Http\Resources\Api\V1\Subscriber\PurchaseInvoiceResource;
use App\Models\Subscriber\PurchaseInvoice;
use App\Models\User;
use App\Services\Subscriber\PurchaseService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;

class PurchaseController extends Controller
{
    public function __construct(private PurchaseService $purchaseService) {}

    public function index(IndexPurchaseRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $result = $this->purchaseService->list($user, $request->validated());
        $paginator = $result['paginator'];

        return ApiResponse::success(
            'Purchases retrieved successfully.',
            [
                'purchases' => PurchaseInvoiceResource::collection($paginator->getCollection())->resolve(),
                'kpis' => $result['kpis'],
            ],
            [
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
            ],
        );
    }

    public function store(StorePurchaseRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $purchase = $this->purchaseService->create($user, $request->validated());

        return ApiResponse::success(
            'Purchase invoice created successfully.',
            ['purchase' => (new PurchaseInvoiceResource($purchase))->resolve()],
            status: 201,
        );
    }

    public function show(PurchaseInvoice $purchase): JsonResponse
    {
        /** @var User $user */
        $user = request()->user();

        $purchase = $this->purchaseService->find($user, $purchase);

        return ApiResponse::success(
            'Purchase invoice retrieved successfully.',
            ['purchase' => (new PurchaseInvoiceResource($purchase))->resolve()],
        );
    }

    public function update(UpdatePurchaseRequest $request, PurchaseInvoice $purchase): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $purchase = $this->purchaseService->update($user, $purchase, $request->validated());

        return ApiResponse::success(
            'Purchase invoice updated successfully.',
            ['purchase' => (new PurchaseInvoiceResource($purchase))->resolve()],
        );
    }

    public function destroy(PurchaseInvoice $purchase): JsonResponse
    {
        /** @var User $user */
        $user = request()->user();

        $this->purchaseService->delete($user, $purchase);

        return ApiResponse::success('Purchase invoice deleted successfully.');
    }

    public function post(PurchaseInvoice $purchase): JsonResponse
    {
        /** @var User $user */
        $user = request()->user();

        $purchase = $this->purchaseService->post($user, $purchase);

        return ApiResponse::success(
            'Purchase invoice posted successfully.',
            ['purchase' => (new PurchaseInvoiceResource($purchase))->resolve()],
        );
    }

    public function pay(PayPurchaseRequest $request, PurchaseInvoice $purchase): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $purchase = $this->purchaseService->pay($user, $purchase, $request->validated());

        return ApiResponse::success(
            'Supplier payment recorded successfully.',
            ['purchase' => (new PurchaseInvoiceResource($purchase))->resolve()],
        );
    }
}

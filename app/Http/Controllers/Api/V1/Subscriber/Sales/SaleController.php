<?php

namespace App\Http\Controllers\Api\V1\Subscriber\Sales;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Subscriber\Sales\StoreSaleRequest;
use App\Http\Resources\Api\V1\Subscriber\InvoiceResource;
use App\Models\User;
use App\Services\Subscriber\SaleService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;

class SaleController extends Controller
{
    public function __construct(private SaleService $saleService) {}

    public function store(StoreSaleRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $invoice = $this->saleService->create($user, $request->validated());

        return ApiResponse::success(
            'Sale completed successfully.',
            ['invoice' => (new InvoiceResource($invoice))->resolve()],
            status: 201,
        );
    }
}

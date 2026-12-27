<?php

namespace App\Http\Controllers\Api\V1\Subscriber\Products;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Subscriber\Products\StoreProductStockRequest;
use App\Http\Resources\Api\V1\Subscriber\ProductResource;
use App\Models\Subscriber\Product;
use App\Models\User;
use App\Services\Subscriber\ProductService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;

class ProductStockController extends Controller
{
    public function __construct(private ProductService $productService) {}

    public function store(StoreProductStockRequest $request, Product $product): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $product = $this->productService->addStock($user, $product, $request->validated());

        return ApiResponse::success(
            'Stock added successfully.',
            ['product' => (new ProductResource($product))->resolve()],
        );
    }
}

<?php

namespace App\Http\Controllers\Api\V1\Subscriber\Products;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Subscriber\Products\IndexProductRequest;
use App\Http\Requests\Api\V1\Subscriber\Products\StoreProductRequest;
use App\Http\Requests\Api\V1\Subscriber\Products\UpdateProductRequest;
use App\Http\Resources\Api\V1\Subscriber\ProductResource;
use App\Models\Subscriber\Product;
use App\Models\User;
use App\Services\Subscriber\ProductService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProductController extends Controller
{
    public function __construct(private ProductService $productService) {}

    public function index(IndexProductRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $paginator = $this->productService->list($user, $request->validated());

        return ApiResponse::success(
            'Products retrieved successfully.',
            [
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

    public function store(StoreProductRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $product = $this->productService->create($user, $request->validated());

        return ApiResponse::success(
            'Product created successfully.',
            ['product' => (new ProductResource($product))->resolve()],
            status: 201,
        );
    }

    public function show(Request $request, Product $product): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $product = $this->productService->show($user, $product);

        return ApiResponse::success(
            'Product retrieved successfully.',
            ['product' => (new ProductResource($product))->resolve()],
        );
    }

    public function update(UpdateProductRequest $request, Product $product): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $product = $this->productService->update($user, $product, $request->validated());

        return ApiResponse::success(
            'Product updated successfully.',
            ['product' => (new ProductResource($product))->resolve()],
        );
    }
}

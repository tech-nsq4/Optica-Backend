<?php

namespace App\Http\Controllers\Api\V1\Subscriber\Products;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Subscriber\Products\AssignProductCostRequest;
use App\Http\Requests\Api\V1\Subscriber\Products\CancelProductCostRequest;
use App\Http\Requests\Api\V1\Subscriber\Products\IndexProductCostRequest;
use App\Http\Resources\Api\V1\Subscriber\ProductCostAssignmentResource;
use App\Models\Subscriber\Product;
use App\Models\Subscriber\ProductCostAssignment;
use App\Models\User;
use App\Services\Subscriber\ProductCostService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProductCostController extends Controller
{
    public function __construct(private ProductCostService $productCostService) {}

    public function unknown(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $products = $this->productCostService->unknown($user);

        return ApiResponse::success('Products without cost retrieved successfully.', [
            'products' => $products,
            'total_qty' => (int) array_sum(array_column($products, 'qty')),
        ]);
    }

    public function index(IndexProductCostRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $productId = $request->validated('product_id');
        $assignments = $this->productCostService->index($user, $productId !== null ? (int) $productId : null);

        return ApiResponse::success('Cost assignments retrieved successfully.', [
            'assignments' => ProductCostAssignmentResource::collection($assignments)->resolve(),
        ]);
    }

    public function store(AssignProductCostRequest $request, Product $product): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $assignment = $this->productCostService->assign($user, $product, (int) $request->validated('unit_cost'), $request->validated('notes'));

        return ApiResponse::success('Product cost set successfully.', [
            'assignment' => (new ProductCostAssignmentResource($assignment))->resolve(),
        ], status: 201);
    }

    public function cancel(CancelProductCostRequest $request, ProductCostAssignment $productCostAssignment): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $assignment = $this->productCostService->cancel($user, $productCostAssignment, $request->validated('reason'));

        return ApiResponse::success('Cost assignment cancelled successfully.', [
            'assignment' => (new ProductCostAssignmentResource($assignment))->resolve(),
        ]);
    }
}

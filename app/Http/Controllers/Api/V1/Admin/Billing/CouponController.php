<?php

namespace App\Http\Controllers\Api\V1\Admin\Billing;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Admin\Billing\StoreCouponRequest;
use App\Http\Resources\Api\V1\Admin\CouponResource;
use App\Models\Admin\Admin;
use App\Services\Admin\BillingService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;

class CouponController extends Controller
{
    public function __construct(private BillingService $billingService) {}

    public function index(): JsonResponse
    {
        $coupons = $this->billingService->listCoupons();

        return ApiResponse::success(
            'Coupons retrieved successfully.',
            [
                'coupons' => CouponResource::collection($coupons)->resolve(),
            ],
        );
    }

    public function store(StoreCouponRequest $request): JsonResponse
    {
        /** @var Admin $admin */
        $admin = $request->user();

        $coupon = $this->billingService->createCoupon($request->validated(), $admin);

        return ApiResponse::success(
            'Coupon created successfully.',
            ['coupon' => (new CouponResource($coupon))->resolve()],
            status: 201,
        );
    }
}

<?php

namespace App\Http\Controllers\Api\V1\Subscriber\Journal;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Subscriber\Journal\CancelVatReturnRequest;
use App\Http\Requests\Api\V1\Subscriber\Journal\PayVatReturnRequest;
use App\Http\Requests\Api\V1\Subscriber\Journal\VatReturnPeriodRequest;
use App\Http\Resources\Api\V1\Subscriber\VatReturnResource;
use App\Models\Subscriber\VatReturn;
use App\Models\User;
use App\Services\Subscriber\VatReturnService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;

class VatReturnController extends Controller
{
    public function __construct(private VatReturnService $vatReturnService) {}

    public function index(): JsonResponse
    {
        /** @var User $user */
        $user = request()->user();

        $result = $this->vatReturnService->index($user);

        return ApiResponse::success(
            'VAT returns retrieved successfully.',
            [
                'closed_through' => $result['closed_through'],
                'next_period_from' => $result['next_period_from'],
                'returns' => VatReturnResource::collection($result['returns'])->resolve(),
            ],
        );
    }

    public function preview(VatReturnPeriodRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return ApiResponse::success(
            'VAT closing preview retrieved successfully.',
            $this->vatReturnService->preview($user, (string) $request->validated('period_to')),
        );
    }

    public function store(VatReturnPeriodRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $vatReturn = $this->vatReturnService->close($user, (string) $request->validated('period_to'));

        return ApiResponse::success(
            'VAT closed successfully.',
            ['vat_return' => (new VatReturnResource($vatReturn))->resolve()],
            status: 201,
        );
    }

    public function pay(PayVatReturnRequest $request, VatReturn $vatReturn): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $vatReturn = $this->vatReturnService->pay($user, $vatReturn, $request->validated());

        return ApiResponse::success(
            'VAT payment recorded successfully.',
            ['vat_return' => (new VatReturnResource($vatReturn))->resolve()],
        );
    }

    public function cancel(CancelVatReturnRequest $request, VatReturn $vatReturn): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $vatReturn = $this->vatReturnService->cancel($user, $vatReturn, $request->validated('reason'));

        return ApiResponse::success(
            'VAT closing cancelled successfully.',
            ['vat_return' => (new VatReturnResource($vatReturn))->resolve()],
        );
    }
}

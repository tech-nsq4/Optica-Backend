<?php

namespace App\Http\Controllers\Api\V1\Subscriber\Journal;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Subscriber\Journal\FiscalYearRequest;
use App\Http\Requests\Api\V1\Subscriber\Journal\ReopenFiscalYearRequest;
use App\Http\Resources\Api\V1\Subscriber\FiscalYearClosingResource;
use App\Models\Subscriber\FiscalYearClosing;
use App\Models\User;
use App\Services\Subscriber\FiscalYearClosingService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;

class FiscalYearController extends Controller
{
    public function __construct(private FiscalYearClosingService $fiscalYearClosingService) {}

    public function index(): JsonResponse
    {
        /** @var User $user */
        $user = request()->user();

        $result = $this->fiscalYearClosingService->index($user);

        return ApiResponse::success(
            'Fiscal years retrieved successfully.',
            [
                'closed_through' => $result['closed_through'],
                'next_year' => $result['next_year'],
                'closings' => FiscalYearClosingResource::collection($result['closings'])->resolve(),
            ],
        );
    }

    public function preview(FiscalYearRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return ApiResponse::success(
            'Fiscal year closing preview retrieved successfully.',
            $this->fiscalYearClosingService->preview($user, (int) $request->validated('year')),
        );
    }

    public function store(FiscalYearRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $closing = $this->fiscalYearClosingService->close($user, (int) $request->validated('year'));

        return ApiResponse::success(
            'Fiscal year closed successfully.',
            ['closing' => (new FiscalYearClosingResource($closing))->resolve()],
            status: 201,
        );
    }

    public function reopen(ReopenFiscalYearRequest $request, FiscalYearClosing $fiscalYearClosing): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $closing = $this->fiscalYearClosingService->reopen($user, $fiscalYearClosing, $request->validated('reason'));

        return ApiResponse::success(
            'Fiscal year reopened successfully.',
            ['closing' => (new FiscalYearClosingResource($closing))->resolve()],
        );
    }
}

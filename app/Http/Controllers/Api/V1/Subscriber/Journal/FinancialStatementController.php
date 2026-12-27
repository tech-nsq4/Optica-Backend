<?php

namespace App\Http\Controllers\Api\V1\Subscriber\Journal;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Subscriber\Journal\FinancialStatementRequest;
use App\Models\User;
use App\Services\Subscriber\FinancialStatementService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class FinancialStatementController extends Controller
{
    public function __construct(private FinancialStatementService $financialStatementService) {}

    public function show(FinancialStatementRequest $request, string $statement): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return ApiResponse::success(
            'Financial statement retrieved successfully.',
            array_merge(
                ['statement' => $statement],
                $this->financialStatementService->show($user, $statement, $request->validated()),
            ),
        );
    }

    public function export(FinancialStatementRequest $request, string $statement): StreamedResponse
    {
        /** @var User $user */
        $user = $request->user();

        return $this->financialStatementService->export($user, $statement, $request->validated());
    }
}

<?php

namespace App\Http\Controllers\Api\V1\Subscriber\Reports;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Subscriber\Reports\ExportReportRequest;
use App\Http\Requests\Api\V1\Subscriber\Reports\ShowReportRequest;
use App\Models\User;
use App\Services\Subscriber\ReportService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    public function __construct(private ReportService $reportService) {}

    public function show(ShowReportRequest $request, string $tab): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return ApiResponse::success(
            'Report retrieved successfully.',
            $this->reportService->show($user, $tab, $request->validated()),
        );
    }

    public function export(ExportReportRequest $request): StreamedResponse
    {
        /** @var User $user */
        $user = $request->user();

        return $this->reportService->export($user, $request->validated());
    }
}

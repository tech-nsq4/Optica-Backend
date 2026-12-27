<?php

namespace App\Http\Controllers\Api\V1\Subscriber\Purchases;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Subscriber\Purchases\ParsePurchaseLinesRequest;
use App\Models\User;
use App\Services\Subscriber\PurchaseLineImportService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PurchaseLineImportController extends Controller
{
    public function __construct(private PurchaseLineImportService $purchaseLineImportService) {}

    public function template(): JsonResponse
    {
        return ApiResponse::success(
            'Purchase lines template retrieved successfully.',
            $this->purchaseLineImportService->template(),
        );
    }

    public function templateCsv(): StreamedResponse
    {
        $template = $this->purchaseLineImportService->template();

        return response()->streamDownload(function () use ($template): void {
            $out = fopen('php://output', 'w');
            if ($out === false) {
                return;
            }
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, $template['headers']);
            foreach ($template['sample'] as $row) {
                fputcsv($out, $row);
            }
            fclose($out);
        }, 'opticflow-purchase-lines-template.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function parse(ParsePurchaseLinesRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return ApiResponse::success(
            'Purchase lines read from the file.',
            $this->purchaseLineImportService->parse($user, $request->file('file')),
        );
    }
}

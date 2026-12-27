<?php

namespace App\Http\Controllers\Api\V1\Subscriber\Products;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Subscriber\Products\UploadProductImportRequest;
use App\Http\Resources\Api\V1\Subscriber\ProductImportResource;
use App\Models\Subscriber\ProductImport;
use App\Models\User;
use App\Services\Subscriber\ProductImportService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ProductImportController extends Controller
{
    public function __construct(private ProductImportService $productImportService) {}

    public function template(): JsonResponse
    {
        return ApiResponse::success(
            'Import template retrieved successfully.',
            $this->productImportService->template(),
        );
    }

    public function templateCsv(): StreamedResponse
    {
        $template = $this->productImportService->template();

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
        }, 'opticflow-products-import-template.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function store(UploadProductImportRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $import = $this->productImportService->upload($user, $request->file('file'));

        return ApiResponse::success(
            'Import uploaded for review.',
            ['import' => (new ProductImportResource($import))->resolve()],
            status: 201,
        );
    }

    public function show(Request $request, ProductImport $import): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $import = $this->productImportService->show($user, $import);

        return ApiResponse::success(
            'Import retrieved successfully.',
            ['import' => (new ProductImportResource($import))->resolve()],
        );
    }

    public function confirm(Request $request, ProductImport $import): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $import = $this->productImportService->confirm($user, $import);

        return ApiResponse::success(
            'Import confirmed successfully.',
            ['import' => (new ProductImportResource($import))->resolve()],
        );
    }
}

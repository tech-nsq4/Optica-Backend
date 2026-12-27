<?php

namespace App\Http\Controllers\Api\V1\Admin\Billing;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\Admin\SubscriptionInvoiceResource;
use App\Models\Admin\SubscriptionInvoice;
use App\Services\Admin\BillingService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BillingController extends Controller
{
    public function __construct(private BillingService $billingService) {}

    public function summary(): JsonResponse
    {
        return ApiResponse::success(
            'Billing summary retrieved successfully.',
            $this->billingService->summary(),
        );
    }

    public function invoices(Request $request): JsonResponse
    {
        $invoices = $this->billingService->listInvoices($request->only('per_page'));

        return ApiResponse::success(
            'Subscription invoices retrieved successfully.',
            [
                'invoices' => SubscriptionInvoiceResource::collection($invoices)->resolve(),
            ],
            [
                'current_page' => $invoices->currentPage(),
                'per_page' => $invoices->perPage(),
                'total' => $invoices->total(),
                'last_page' => $invoices->lastPage(),
            ],
        );
    }

    public function failedPayments(): JsonResponse
    {
        $invoices = $this->billingService->listFailedPayments();

        return ApiResponse::success(
            'Failed payments retrieved successfully.',
            [
                'failed_payments' => SubscriptionInvoiceResource::collection($invoices)->resolve(),
            ],
        );
    }

    public function retry(SubscriptionInvoice $invoice): JsonResponse
    {
        $invoice = $this->billingService->retryInvoice($invoice);

        return ApiResponse::success(
            'Payment retry completed successfully.',
            ['invoice' => (new SubscriptionInvoiceResource($invoice))->resolve()],
        );
    }

    public function paymentLink(SubscriptionInvoice $invoice): JsonResponse
    {
        $invoice = $this->billingService->createPaymentLink($invoice);

        return ApiResponse::success(
            'Payment link created successfully.',
            ['invoice' => (new SubscriptionInvoiceResource($invoice))->resolve()],
        );
    }
}

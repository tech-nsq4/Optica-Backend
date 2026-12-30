<?php

namespace App\Http\Controllers\Api\V1\Subscriber\Invoices;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Subscriber\Invoices\IndexInvoiceRequest;
use App\Http\Requests\Api\V1\Subscriber\Invoices\StoreCreditNoteRequest;
use App\Http\Requests\Api\V1\Subscriber\Invoices\StoreDebitNoteRequest;
use App\Http\Resources\Api\V1\Subscriber\InvoiceResource;
use App\Models\Subscriber\Invoice;
use App\Models\User;
use App\Services\Subscriber\CustomerMessagingService;
use App\Services\Subscriber\InvoiceService;
use App\Services\Subscriber\ReturnService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;

class InvoiceController extends Controller
{
    public function __construct(
        private InvoiceService $invoiceService,
        private ReturnService $returnService,
        private CustomerMessagingService $customerMessagingService,
    ) {}

    public function index(IndexInvoiceRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $result = $this->invoiceService->list($user, $request->validated());
        $paginator = $result['paginator'];

        return ApiResponse::success(
            'Invoices retrieved successfully.',
            [
                'invoices' => InvoiceResource::collection($paginator->getCollection())->resolve(),
                'page_totals' => $result['page_totals'],
            ],
            [
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
            ],
        );
    }

    public function show(Invoice $invoice): JsonResponse
    {
        /** @var User $user */
        $user = request()->user();

        $invoice = $this->invoiceService->findForSubscriber($user, $invoice);

        return ApiResponse::success(
            'Invoice retrieved successfully.',
            ['invoice' => (new InvoiceResource($invoice))->resolve()],
        );
    }

    public function send(Invoice $invoice): JsonResponse
    {
        /** @var User $user */
        $user = request()->user();

        $result = $this->customerMessagingService->sendInvoice(
            $this->invoiceService->findForSubscriber($user, $invoice),
        );

        return ApiResponse::success(
            'Invoice sent successfully.',
            ['channel' => $result['channel']],
        );
    }

    public function returnContext(Invoice $invoice): JsonResponse
    {
        /** @var User $user */
        $user = request()->user();

        $context = $this->returnService->context($user, $invoice);

        return ApiResponse::success(
            'Return context retrieved successfully.',
            [
                'invoice' => (new InvoiceResource($context['invoice']))->resolve(),
                'lines' => $context['lines'],
                'already_refunded' => $context['already_refunded'],
                'paid' => $context['paid'],
                'insurance_share' => $context['insurance_share'],
                'requires_approval_above' => $context['requires_approval_above'],
            ],
        );
    }

    public function creditNotes(Invoice $invoice): JsonResponse
    {
        /** @var User $user */
        $user = request()->user();

        return ApiResponse::success(
            'Credit notes retrieved successfully.',
            ['invoices' => InvoiceResource::collection($this->invoiceService->creditNotes($user, $invoice))->resolve()],
        );
    }

    public function storeCreditNote(StoreCreditNoteRequest $request, Invoice $invoice): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $credit = $this->returnService->createCreditNote($user, $invoice, $request->validated());

        return ApiResponse::success(
            'Credit note issued successfully.',
            ['invoice' => (new InvoiceResource($credit))->resolve()],
            status: 201,
        );
    }

    public function storeDebitNote(StoreDebitNoteRequest $request, Invoice $invoice): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $debit = $this->returnService->createDebitNote($user, $invoice, $request->validated());

        return ApiResponse::success(
            'Debit note issued successfully.',
            ['invoice' => (new InvoiceResource($debit))->resolve()],
            status: 201,
        );
    }
}

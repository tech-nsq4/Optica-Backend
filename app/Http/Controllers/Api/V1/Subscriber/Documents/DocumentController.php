<?php

namespace App\Http\Controllers\Api\V1\Subscriber\Documents;

use App\Http\Controllers\Controller;
use App\Models\Subscriber\Invoice;
use App\Models\Subscriber\Prescription;
use App\Models\User;
use App\Services\Subscriber\DocumentPdfService;
use Illuminate\Http\Response;

class DocumentController extends Controller
{
    public function __construct(private DocumentPdfService $documentPdfService) {}

    public function invoice(Invoice $invoice): Response
    {
        /** @var User $user */
        $user = request()->user();

        if (request()->query('format') === 'html') {
            return $this->documentPdfService->invoiceHtmlResponse($user, $invoice);
        }

        return $this->documentPdfService->invoicePdfResponse($user, $invoice);
    }

    public function prescription(Prescription $prescription): Response
    {
        /** @var User $user */
        $user = request()->user();

        if (request()->query('format') === 'html') {
            return $this->documentPdfService->prescriptionHtmlResponse($user, $prescription);
        }

        return $this->documentPdfService->prescriptionPdfResponse($user, $prescription);
    }
}

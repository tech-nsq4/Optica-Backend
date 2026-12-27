<?php

namespace App\Services\Subscriber;

use App\Models\Subscriber\Invoice;
use App\Models\Subscriber\Prescription;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;

class DocumentPdfService
{
    public function __construct(
        private InvoiceService $invoiceService,
        private PrescriptionService $prescriptionService,
    ) {}

    public function invoicePdfResponse(User $user, Invoice $invoice): Response
    {
        $invoice = $this->invoiceService->findForSubscriber($user, $invoice);
        $invoice->loadMissing('subscriber');

        $pdf = Pdf::loadView('subscriber.documents.invoice', [
            'invoice' => $invoice,
            'subscriber' => $invoice->subscriber,
            'branch' => $invoice->branch,
            'customer' => $invoice->customer,
            'lines' => $invoice->lines,
        ])->setPaper('a4');

        $filename = 'invoice-'.preg_replace('/[^A-Za-z0-9_-]+/', '-', (string) $invoice->number).'.pdf';

        return $pdf->download($filename);
    }

    public function prescriptionPdfResponse(User $user, Prescription $prescription): Response
    {
        $prescription = $this->prescriptionService->findForSubscriber($user, $prescription);
        $prescription->loadMissing('subscriber');

        $pdf = Pdf::loadView('subscriber.documents.prescription', [
            'prescription' => $prescription,
            'subscriber' => $prescription->subscriber,
            'branch' => $prescription->branch,
            'customer' => $prescription->customer,
            'examiner' => $prescription->examiner,
        ])->setPaper('a4');

        return $pdf->download('prescription-'.$prescription->id.'.pdf');
    }
}

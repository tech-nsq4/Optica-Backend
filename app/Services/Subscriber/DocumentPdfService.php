<?php

namespace App\Services\Subscriber;

use App\Enums\Subscriber\InvoiceType;
use App\Models\Subscriber\Invoice;
use App\Models\Subscriber\Prescription;
use App\Models\User;
use App\Support\BusinessTime;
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
        $pdf = Pdf::loadView('subscriber.documents.invoice', $this->invoiceViewData($user, $invoice))->setPaper('a4');

        $filename = 'invoice-'.preg_replace('/[^A-Za-z0-9_-]+/', '-', (string) $invoice->number).'.pdf';

        return $pdf->download($filename);
    }

    /**
     * The same document for browser printing, which shapes Arabic text correctly.
     */
    public function invoiceHtmlResponse(User $user, Invoice $invoice): Response
    {
        return response()->view('subscriber.documents.invoice', $this->invoiceViewData($user, $invoice));
    }

    /**
     * @return array<string, mixed>
     */
    private function invoiceViewData(User $user, Invoice $invoice): array
    {
        $invoice = $this->invoiceService->findForSubscriber($user, $invoice);
        $invoice->loadMissing('subscriber');

        return [
            'invoice' => $invoice,
            'subscriber' => $invoice->subscriber,
            'branch' => $invoice->branch,
            'customer' => $invoice->customer,
            'lines' => $invoice->lines,
            'isCredit' => $invoice->type === InvoiceType::Credit,
            'issuedAt' => $invoice->issued_at?->copy()->timezone(BusinessTime::TIMEZONE),
        ];
    }

    public function prescriptionPdfResponse(User $user, Prescription $prescription): Response
    {
        $pdf = Pdf::loadView('subscriber.documents.prescription', $this->prescriptionViewData($user, $prescription))->setPaper('a4');

        return $pdf->download('prescription-'.$prescription->id.'.pdf');
    }

    /**
     * The same document for browser printing, which shapes Arabic text correctly.
     */
    public function prescriptionHtmlResponse(User $user, Prescription $prescription): Response
    {
        return response()->view('subscriber.documents.prescription', $this->prescriptionViewData($user, $prescription));
    }

    /**
     * @return array<string, mixed>
     */
    private function prescriptionViewData(User $user, Prescription $prescription): array
    {
        $prescription = $this->prescriptionService->findForSubscriber($user, $prescription);
        $prescription->loadMissing('subscriber');

        return [
            'prescription' => $prescription,
            'subscriber' => $prescription->subscriber,
            'branch' => $prescription->branch,
            'customer' => $prescription->customer,
            'examiner' => $prescription->examiner,
            'examinedOn' => $prescription->examined_at?->copy()->timezone(BusinessTime::TIMEZONE)->toDateString(),
        ];
    }
}

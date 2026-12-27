<?php

namespace App\Actions\Admin;

use App\Enums\Admin\SubscriptionInvoiceStatus;
use App\Models\Admin\SubscriptionInvoice;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CreateSubscriptionInvoicePaymentLinkAction
{
    public function handle(SubscriptionInvoice $invoice): SubscriptionInvoice
    {
        if (! in_array($invoice->status, [
            SubscriptionInvoiceStatus::Failed,
            SubscriptionInvoiceStatus::Open,
        ], true)) {
            throw ValidationException::withMessages([
                'invoice' => ['Payment links can only be created for open or failed invoices.'],
            ]);
        }

        $token = Str::lower(Str::random(40));
        $invoice->payment_link_url = url('/pay/subscription/'.$invoice->id.'?token='.$token);
        $invoice->save();

        return $invoice->fresh(['subscriber']) ?? $invoice;
    }
}

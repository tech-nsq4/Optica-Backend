<?php

namespace App\Actions\Admin;

use App\Enums\Admin\SubscriptionInvoiceStatus;
use App\Enums\Admin\SubscriptionPaymentStatus;
use App\Models\Admin\SubscriptionInvoice;
use App\Models\Admin\SubscriptionPayment;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RetrySubscriptionInvoicePaymentAction
{
    public function handle(SubscriptionInvoice $invoice): SubscriptionInvoice
    {
        if ($invoice->status !== SubscriptionInvoiceStatus::Failed) {
            throw ValidationException::withMessages([
                'invoice' => ['Only failed invoices can be retried.'],
            ]);
        }

        if ($invoice->attempt_count >= $invoice->max_attempts) {
            throw ValidationException::withMessages([
                'invoice' => ['Maximum payment attempts reached.'],
            ]);
        }

        return DB::transaction(function () use ($invoice): SubscriptionInvoice {
            $invoice->attempt_count++;
            $invoice->last_attempt_at = now();

            // Stub gateway until Moyasar/Tap is wired: retry marks the invoice paid.
            SubscriptionPayment::query()->create([
                'subscription_invoice_id' => $invoice->id,
                'amount' => $invoice->total_amount,
                'status' => SubscriptionPaymentStatus::Succeeded,
                'gateway' => 'stub',
                'gateway_reference' => 'retry-'.now()->format('YmdHis').'-'.$invoice->id,
                'attempted_at' => now(),
            ]);

            $invoice->status = SubscriptionInvoiceStatus::Paid;
            $invoice->paid_at = now();
            $invoice->failure_reason = null;
            $invoice->save();

            return $invoice->fresh(['subscriber', 'payments']) ?? $invoice;
        });
    }
}

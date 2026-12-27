<?php

namespace App\Enums\Admin;

enum SubscriptionInvoiceStatus: string
{
    case Open = 'open';
    case Paid = 'paid';
    case Failed = 'failed';
    case Void = 'void';
}

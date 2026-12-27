<?php

namespace App\Enums\Subscriber;

enum InvoiceType: string
{
    case Sale = 'sale';
    case Credit = 'credit';
    case Debit = 'debit';
}

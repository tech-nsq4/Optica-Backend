<?php

namespace App\Enums\Subscriber;

enum InvoiceSubtype: string
{
    case Simplified = 'simplified';
    case Standard = 'standard';
}

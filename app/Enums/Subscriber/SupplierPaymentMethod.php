<?php

namespace App\Enums\Subscriber;

enum SupplierPaymentMethod: string
{
    case Cash = 'cash';
    case Transfer = 'transfer';
    case Cheque = 'cheque';
}

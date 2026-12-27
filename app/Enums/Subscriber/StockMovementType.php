<?php

namespace App\Enums\Subscriber;

enum StockMovementType: string
{
    case Sale = 'sale';
    case Return = 'return';
    case SupplierReturn = 'supplier_return';
    case TransferOut = 'transfer_out';
    case TransferIn = 'transfer_in';
    case Receipt = 'receipt';
    case Adjustment = 'adjustment';
    case Count = 'count';
    case Opening = 'opening';
}

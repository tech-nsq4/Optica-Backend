<?php

namespace App\Enums\Subscriber;

enum SequenceType: string
{
    case Invoice = 'invoice';
    case Order = 'order';
    case Credit = 'credit';
    case Debit = 'debit';
    case Transfer = 'transfer';
    case StockReceipt = 'stock_receipt';
    case Claim = 'claim';
    case Purchase = 'purchase';
    case PurchaseReturn = 'purchase_return';
    case Journal = 'journal';
}

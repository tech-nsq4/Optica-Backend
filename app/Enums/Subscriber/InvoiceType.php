<?php

namespace App\Enums\Subscriber;

enum InvoiceType: string
{
    case Sale = 'sale';
    case Credit = 'credit';
    case Debit = 'debit';

    public function labelAr(): string
    {
        return match ($this) {
            self::Sale => 'فاتورة',
            self::Credit => 'إشعار دائن',
            self::Debit => 'إشعار مدين',
        };
    }
}

<?php

namespace App\Enums\Subscriber;

enum TreasuryEntryKind: string
{
    case In = 'in';
    case Out = 'out';
    case Transfer = 'transfer';

    public function labelAr(): string
    {
        return match ($this) {
            self::In => 'سند قبض',
            self::Out => 'سند صرف',
            self::Transfer => 'تحويل',
        };
    }
}

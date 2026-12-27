<?php

namespace App\Enums\Subscriber;

enum TransferStatus: string
{
    case InTransit = 'in_transit';
    case Received = 'received';
    case Discrepancy = 'discrepancy';
    case Cancelled = 'cancelled';

    public function labelAr(): string
    {
        return match ($this) {
            self::InTransit => 'في الطريق',
            self::Received => 'مستلم',
            self::Discrepancy => 'نقص قطعة',
            self::Cancelled => 'ملغي',
        };
    }

    public function isOpen(): bool
    {
        return $this === self::InTransit;
    }
}

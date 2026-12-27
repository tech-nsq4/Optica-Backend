<?php

namespace App\Enums\Subscriber;

enum PurchaseInvoiceStatus: string
{
    case Draft = 'draft';
    case Posted = 'posted';
    case Void = 'void';

    public function labelAr(): string
    {
        return match ($this) {
            self::Draft => 'مسودة',
            self::Posted => 'مُرحّلة',
            self::Void => 'ملغاة',
        };
    }

    public function isEditable(): bool
    {
        return $this === self::Draft;
    }
}

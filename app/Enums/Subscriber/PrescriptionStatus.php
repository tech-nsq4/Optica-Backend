<?php

namespace App\Enums\Subscriber;

enum PrescriptionStatus: string
{
    case Draft = 'draft';
    case Final = 'final';

    public function labelAr(): string
    {
        return match ($this) {
            self::Draft => 'مسودة',
            self::Final => 'نهائية',
        };
    }
}

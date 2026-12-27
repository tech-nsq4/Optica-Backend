<?php

namespace App\Enums\Subscriber;

enum PrescriptionType: string
{
    case Distance = 'distance';
    case Reading = 'reading';
    case Progressive = 'progressive';
    case Contact = 'contact';

    public function labelAr(): string
    {
        return match ($this) {
            self::Distance => 'بعيد',
            self::Reading => 'قراءة',
            self::Progressive => 'متعدد البؤر',
            self::Contact => 'عدسات لاصقة',
        };
    }
}

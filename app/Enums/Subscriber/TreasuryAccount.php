<?php

namespace App\Enums\Subscriber;

enum TreasuryAccount: string
{
    case Cash = 'cash';
    case Bank = 'bank';

    public function labelAr(): string
    {
        return match ($this) {
            self::Cash => 'الصندوق النقدي',
            self::Bank => 'البنك',
        };
    }
}

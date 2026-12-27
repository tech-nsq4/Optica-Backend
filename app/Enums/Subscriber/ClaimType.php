<?php

namespace App\Enums\Subscriber;

enum ClaimType: string
{
    case Eligibility = 'eligibility';
    case Preauthorization = 'preauthorization';
    case Claim = 'claim';

    public function labelAr(): string
    {
        return match ($this) {
            self::Eligibility => 'أهلية',
            self::Preauthorization => 'موافقة مسبقة',
            self::Claim => 'مطالبة',
        };
    }
}

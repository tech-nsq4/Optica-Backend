<?php

namespace App\Enums\Subscriber;

enum FixedAssetAcquisition: string
{
    case Purchase = 'purchase';
    case Existing = 'existing';

    public function labelAr(): string
    {
        return match ($this) {
            self::Purchase => 'شراء جديد',
            self::Existing => 'أصل قديم مملوك من قبل',
        };
    }
}

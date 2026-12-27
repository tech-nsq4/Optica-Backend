<?php

namespace App\Enums\Subscriber;

enum ExamFollowUpCloseReason: string
{
    case Later = 'later';
    case RxOnly = 'rx_only';
    case BoughtElsewhere = 'bought_elsewhere';
    case Price = 'price';
    case Other = 'other';

    public function labelAr(): string
    {
        return match ($this) {
            self::Later => 'سيعود لاحقًا',
            self::RxOnly => 'وصفة فقط بدون نظارة',
            self::BoughtElsewhere => 'اشترى من مكان آخر',
            self::Price => 'السعر',
            self::Other => 'أخرى',
        };
    }
}

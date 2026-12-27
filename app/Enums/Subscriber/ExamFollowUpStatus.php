<?php

namespace App\Enums\Subscriber;

enum ExamFollowUpStatus: string
{
    case Open = 'open';
    case Sold = 'sold';
    case Closed = 'closed';

    public function labelAr(): string
    {
        return match ($this) {
            self::Open => 'بانتظار البيع',
            self::Sold => 'بِيع',
            self::Closed => 'مُغلقة',
        };
    }
}

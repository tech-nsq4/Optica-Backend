<?php

namespace App\Enums\Subscriber;

enum ReturnReason: string
{
    case ManufacturingDefect = 'manufacturing_defect';
    case FrameNotSuitable = 'frame_not_suitable';
    case OrderError = 'order_error';
    case ChangedMind = 'changed_mind';

    public function labelAr(): string
    {
        return match ($this) {
            self::ManufacturingDefect => 'عيب مصنعي',
            self::FrameNotSuitable => 'الإطار لا يناسب العميل',
            self::OrderError => 'خطأ في الطلب',
            self::ChangedMind => 'العميل غيّر رأيه خلال فترة الاسترجاع',
        };
    }
}

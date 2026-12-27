<?php

namespace App\Enums\Subscriber;

enum AppointmentStatus: string
{
    case Booked = 'booked';
    case Arrived = 'arrived';
    case Done = 'done';
    case Noshow = 'noshow';
    case Cancelled = 'cancelled';

    public function labelAr(): string
    {
        return match ($this) {
            self::Booked => 'محجوز',
            self::Arrived => 'وصل',
            self::Done => 'مكتمل',
            self::Noshow => 'لم يحضر',
            self::Cancelled => 'ملغي',
        };
    }

    public function blocksSlot(): bool
    {
        return $this !== self::Cancelled;
    }
}

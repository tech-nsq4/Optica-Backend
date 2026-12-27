<?php

namespace App\Enums\Subscriber;

enum AppointmentType: string
{
    case Exam = 'exam';
    case ContactTrial = 'contact_trial';
    case FollowUp = 'follow_up';
    case Pickup = 'pickup';

    public function labelAr(): string
    {
        return match ($this) {
            self::Exam => 'فحص نظر شامل',
            self::ContactTrial => 'تجربة عدسات لاصقة',
            self::FollowUp => 'متابعة',
            self::Pickup => 'استلام نظارة',
        };
    }

    public function defaultDurationMin(): int
    {
        return match ($this) {
            self::Exam, self::ContactTrial => 30,
            self::FollowUp, self::Pickup => 15,
        };
    }
}

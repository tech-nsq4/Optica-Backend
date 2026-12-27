<?php

namespace App\Enums\Admin;

enum SupportTicketPriority: string
{
    case Urgent = 'urgent';
    case Normal = 'normal';
    case Feature = 'feature';

    public function labelAr(): string
    {
        return match ($this) {
            self::Urgent => 'عاجلة',
            self::Normal => 'عادية',
            self::Feature => 'ميزة',
        };
    }
}

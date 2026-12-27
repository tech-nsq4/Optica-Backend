<?php

namespace App\Enums\Admin;

enum SupportTicketStatus: string
{
    case Open = 'open';
    case WaitingShop = 'waiting_shop';
    case Closed = 'closed';

    public function labelAr(): string
    {
        return match ($this) {
            self::Open => 'مفتوحة',
            self::WaitingShop => 'بانتظار المحل',
            self::Closed => 'مغلقة',
        };
    }
}

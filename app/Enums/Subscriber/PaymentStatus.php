<?php

namespace App\Enums\Subscriber;

enum PaymentStatus: string
{
    case Captured = 'captured';
    case Pending = 'pending';
}

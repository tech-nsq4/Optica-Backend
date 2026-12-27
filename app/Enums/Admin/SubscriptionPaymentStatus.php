<?php

namespace App\Enums\Admin;

enum SubscriptionPaymentStatus: string
{
    case Pending = 'pending';
    case Succeeded = 'succeeded';
    case Failed = 'failed';
}

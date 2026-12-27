<?php

namespace App\Enums\Admin;

enum PaymentGateway: string
{
    case Moyasar = 'moyasar';
    case Tap = 'tap';
}

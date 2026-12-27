<?php

namespace App\Enums\Subscriber;

enum PurchasePriceMode: string
{
    case Inclusive = 'inclusive';
    case Exclusive = 'exclusive';
}

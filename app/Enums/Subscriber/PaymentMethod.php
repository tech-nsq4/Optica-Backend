<?php

namespace App\Enums\Subscriber;

enum PaymentMethod: string
{
    case Cash = 'cash';
    case Mada = 'mada';
    case Card = 'card';
    case Transfer = 'transfer';
    case Insurance = 'insurance';
}

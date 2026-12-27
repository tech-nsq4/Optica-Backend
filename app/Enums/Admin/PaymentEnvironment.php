<?php

namespace App\Enums\Admin;

enum PaymentEnvironment: string
{
    case Production = 'production';
    case Sandbox = 'sandbox';
}

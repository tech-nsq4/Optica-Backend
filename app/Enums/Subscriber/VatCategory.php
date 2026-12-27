<?php

namespace App\Enums\Subscriber;

enum VatCategory: string
{
    case Standard = 'S';
    case Zero = 'Z';
    case Exempt = 'E';
}

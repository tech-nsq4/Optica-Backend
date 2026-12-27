<?php

namespace App\Enums\Subscriber;

enum ClaimSource: string
{
    case Draft = 'draft';
    case Gateway = 'gateway';
    case Manual = 'manual';
}

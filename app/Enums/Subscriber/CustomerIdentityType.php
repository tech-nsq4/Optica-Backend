<?php

namespace App\Enums\Subscriber;

enum CustomerIdentityType: string
{
    case NationalId = 'national_id';
    case Iqama = 'iqama';
    case Border = 'border';
    case Passport = 'passport';
}

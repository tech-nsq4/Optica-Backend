<?php

namespace App\Enums\Subscriber;

enum PreferredChannel: string
{
    case Whatsapp = 'whatsapp';
    case Sms = 'sms';
    case Call = 'call';
}

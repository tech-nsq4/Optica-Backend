<?php

namespace App\Enums\Admin;

enum WhatsappProvider: string
{
    case Dialog360 = '360dialog';
    case Twilio = 'twilio';
}

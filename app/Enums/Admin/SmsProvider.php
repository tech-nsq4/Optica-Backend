<?php

namespace App\Enums\Admin;

enum SmsProvider: string
{
    case Unifonic = 'unifonic';
    case Taqnyat = 'taqnyat';
}

<?php

namespace App\Enums\Admin;

enum AnnouncementType: string
{
    case Info = 'info';
    case Warning = 'warning';
    case Feature = 'feature';
}

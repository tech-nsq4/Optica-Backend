<?php

namespace App\Enums\Admin;

enum HealthCheckStatus: string
{
    case Ok = 'ok';
    case Warn = 'warn';
    case Danger = 'danger';
}

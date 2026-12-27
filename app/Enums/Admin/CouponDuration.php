<?php

namespace App\Enums\Admin;

enum CouponDuration: string
{
    case FirstMonth = 'first_month';
    case FirstThreeMonths = 'first_3_months';
    case Forever = 'forever';
}

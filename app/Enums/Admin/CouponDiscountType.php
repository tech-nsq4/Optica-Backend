<?php

namespace App\Enums\Admin;

enum CouponDiscountType: string
{
    case Percent = 'percent';
    case Fixed = 'fixed';
    case FreeMonths = 'free_months';
}

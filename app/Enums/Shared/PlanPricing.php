<?php

namespace App\Enums\Shared;

enum PlanPricing: string
{
    case PerBranch = 'per_branch';
    case Flat = 'flat';
}

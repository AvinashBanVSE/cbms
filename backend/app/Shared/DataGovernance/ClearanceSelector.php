<?php

declare(strict_types=1);

namespace App\Shared\DataGovernance;

enum ClearanceSelector: string
{
    case Selected = 'Selected';
    case CurrentEligibleSnapshot = 'CurrentEligibleSnapshot';
    case ExplicitDynamicEligible = 'ExplicitDynamicEligible';
}

<?php

declare(strict_types=1);

namespace App\Application\Commercial;

enum CommercialEntitlementEligibilityState: string
{
    case Effective = 'effective';
    case Restricted = 'restricted';
    case NotApplicable = 'not_applicable';
    case Missing = 'missing';
}

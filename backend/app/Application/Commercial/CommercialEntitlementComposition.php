<?php

declare(strict_types=1);

namespace App\Application\Commercial;

enum CommercialEntitlementComposition: string
{
    case Additive = 'additive';
    case Maximum = 'maximum';
    case Boolean = 'boolean';
    case Exclusive = 'exclusive';
    case Replacement = 'replacement';
}

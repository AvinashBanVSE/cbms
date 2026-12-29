<?php

declare(strict_types=1);

namespace App\Application\Commercial;

enum CommercialPolicyModel: string
{
    case Commission = 'commission';
    case Wholesale2A = 'wholesale_2a';
    case Wholesale2B = 'wholesale_2b';
    case DirectSales = 'direct_sales';
}

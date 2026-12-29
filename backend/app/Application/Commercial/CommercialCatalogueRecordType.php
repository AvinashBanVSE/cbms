<?php

declare(strict_types=1);

namespace App\Application\Commercial;

enum CommercialCatalogueRecordType: string
{
    case BasePlanFamily = 'base_plan_family';
    case Product = 'product';
    case PriceBook = 'price_book';
    case CommercialPolicy = 'commercial_policy';
    case Module = 'module';
    case Entitlement = 'entitlement';
    case AddonType = 'addon_type';
    case Capacity = 'capacity';
}

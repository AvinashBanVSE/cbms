<?php

declare(strict_types=1);

namespace App\Application\Commercial;

enum CommercialCapacityKind: string
{
    case DomainCustom = 'domain.custom';
    case BrandingCustom = 'branding.custom';
    case Client = 'client';
    case UnifiedStorage = 'storage.unified';
}

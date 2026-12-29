<?php

declare(strict_types=1);

namespace App\Application\Commercial;

enum CommercialAddonType: string
{
    case Capacity = 'capacity';
    case Feature = 'feature';
    case Usage = 'usage';
    case Service = 'service';
}

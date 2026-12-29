<?php

declare(strict_types=1);

namespace App\Application\Commercial;

enum CommercialSubscriptionFamily: string
{
    case ServiceProvider = 'service_provider';
    case Customer = 'customer';
}

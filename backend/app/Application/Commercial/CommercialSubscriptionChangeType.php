<?php

declare(strict_types=1);

namespace App\Application\Commercial;

enum CommercialSubscriptionChangeType: string
{
    case Upgrade = 'upgrade';
    case Downgrade = 'downgrade';
    case Amendment = 'amendment';
    case Cancellation = 'cancellation';
}

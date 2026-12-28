<?php

declare(strict_types=1);

namespace App\Application\Installation;

/** Durable outcome state for one private owner delivery attempt. */
enum InstallationOwnerDeliveryState: string
{
    case Pending = 'pending';
    case Claimed = 'claimed';
    case Delivered = 'delivered';
    case Uncertain = 'uncertain';
}

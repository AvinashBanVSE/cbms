<?php

declare(strict_types=1);

namespace App\Application\Communication;

/** The non-serving Recovery Notice Delivery states implemented by this slice. */
enum RecoveryNoticeDeliveryState: string
{
    case Pending = 'pending';
    case Suppressed = 'suppressed';
}

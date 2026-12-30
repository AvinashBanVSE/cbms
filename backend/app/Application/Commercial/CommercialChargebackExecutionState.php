<?php

declare(strict_types=1);

namespace App\Application\Commercial;

enum CommercialChargebackExecutionState: string
{
    case Pending = 'pending';
    case Processing = 'processing';
    case Successful = 'successful';
    case Failed = 'failed';
    case Cancelled = 'cancelled';
}

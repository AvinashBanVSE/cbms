<?php

declare(strict_types=1);

namespace App\Application\Commercial;

enum CommercialOrderState: string
{
    case Draft = 'draft';
    case Pending = 'pending';
    case Completed = 'completed';
    case Cancelled = 'cancelled';
    case Expired = 'expired';
    case Failed = 'failed';
}

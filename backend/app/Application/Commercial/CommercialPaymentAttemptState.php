<?php

declare(strict_types=1);

namespace App\Application\Commercial;

enum CommercialPaymentAttemptState: string
{
    case Initiated = 'initiated';
    case Processing = 'processing';
    case Successful = 'successful';
    case Failed = 'failed';
    case ReversedRefunded = 'reversed_refunded';
}

<?php

declare(strict_types=1);

namespace App\Application\Support;

enum SupportSlaMeasurementOutcome: string
{
    case Started = 'started';
    case Met = 'met';
    case Breached = 'breached';
    case Cancelled = 'cancelled';
    case Unknown = 'unknown';
}

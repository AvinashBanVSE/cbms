<?php

declare(strict_types=1);

namespace App\Application\Support;

enum SupportSlaCycleType: string
{
    case FirstMeaningfulResponse = 'first_meaningful_response';
    case Assignment = 'assignment';
    case NextMeaningfulResponse = 'next_meaningful_response';
    case PeriodicUpdate = 'periodic_update';
    case Resolution = 'resolution';
    case Closure = 'closure';
    case CustomerWaiting = 'customer_waiting';
    case TotalElapsed = 'total_elapsed';
}

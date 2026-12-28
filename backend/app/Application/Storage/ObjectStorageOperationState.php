<?php

declare(strict_types=1);

namespace App\Application\Storage;

/** Provider outcomes remain explicit; an absent response is never success. */
enum ObjectStorageOperationState: string
{
    case Committed = 'committed';
    case Uncertain = 'uncertain';
    case NotFound = 'not_found';
    case Rejected = 'rejected';
    case Unavailable = 'unavailable';
}

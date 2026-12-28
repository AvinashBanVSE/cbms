<?php

declare(strict_types=1);

namespace App\Application\Storage;

/** A scan result is evidence only; it does not grant storage or read authority. */
enum ObjectStorageContentScanState: string
{
    case Passed = 'passed';
    case Rejected = 'rejected';
    case Quarantined = 'quarantined';
    case Unavailable = 'unavailable';
}

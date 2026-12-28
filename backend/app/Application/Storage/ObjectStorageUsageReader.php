<?php

declare(strict_types=1);

namespace App\Application\Storage;

use App\Shared\Identity\CanonicalIdentifier;

/**
 * Provider-neutral logical usage boundary. Implementations must use the
 * approved attribution and reservation contract; physical provider metrics
 * cannot satisfy this interface.
 */
interface ObjectStorageUsageReader
{
    public function forContext(
        CanonicalIdentifier $context,
        CanonicalIdentifier $actor,
        string $reason,
    ): ObjectStorageUsageSnapshot;
}

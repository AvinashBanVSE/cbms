<?php

declare(strict_types=1);

namespace App\Application\Storage;

use App\Shared\Identity\CanonicalIdentifier;
use InvalidArgumentException;

/** Keeps combined usage unavailable until an approved database-byte attribution method exists. */
final class FailClosedObjectStorageLogicalDatabaseUsageReader implements ObjectStorageLogicalDatabaseUsageReader
{
    public function forContext(
        CanonicalIdentifier $context,
        CanonicalIdentifier $actor,
        string $reason,
    ): int {
        throw new InvalidArgumentException('Object storage logical database usage attribution unavailable.');
    }
}

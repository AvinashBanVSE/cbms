<?php

declare(strict_types=1);

namespace App\Application\Storage;

use App\Shared\Identity\CanonicalIdentifier;

/** Reads approved, attributable logical database bytes; physical database size cannot satisfy this contract. */
interface ObjectStorageLogicalDatabaseUsageReader
{
    public function forContext(
        CanonicalIdentifier $context,
        CanonicalIdentifier $actor,
        string $reason,
    ): int;
}

<?php

declare(strict_types=1);

namespace App\Application\Storage;

use App\Shared\Identity\CanonicalIdentifier;

/**
 * Reads attributable logical file bytes without exposing provider metrics.
 * Database bytes are deliberately outside this contract until their approved
 * measurement method is available.
 */
interface ObjectStorageLogicalFileUsageReader
{
    public function forContext(
        CanonicalIdentifier $context,
        CanonicalIdentifier $actor,
        string $reason,
    ): int;
}

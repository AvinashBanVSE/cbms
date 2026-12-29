<?php

declare(strict_types=1);

namespace App\Application\Storage;

use App\Shared\Identity\CanonicalIdentifier;

/** Supplies an independently produced, policy-bound logical database measurement. */
interface ObjectStorageLogicalDatabaseUsageEvidenceProvider
{
    public function evidenceForContext(
        CanonicalIdentifier $context,
        CanonicalIdentifier $actor,
        string $reason,
    ): ObjectStorageLogicalDatabaseUsageEvidence;
}

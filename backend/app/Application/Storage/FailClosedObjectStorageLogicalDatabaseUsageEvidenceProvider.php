<?php

declare(strict_types=1);

namespace App\Application\Storage;

use App\Shared\Identity\CanonicalIdentifier;
use InvalidArgumentException;

/** No measurement evidence is available until the approved attribution policy is wired. */
final class FailClosedObjectStorageLogicalDatabaseUsageEvidenceProvider implements ObjectStorageLogicalDatabaseUsageEvidenceProvider
{
    public function evidenceForContext(
        CanonicalIdentifier $context,
        CanonicalIdentifier $actor,
        string $reason,
    ): ObjectStorageLogicalDatabaseUsageEvidence {
        throw new InvalidArgumentException('Object storage logical database measurement evidence unavailable.');
    }
}

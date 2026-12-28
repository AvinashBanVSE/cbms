<?php

declare(strict_types=1);

namespace App\Application\Storage;

use App\Shared\Identity\CanonicalIdentifier;
use InvalidArgumentException;

/** No usage or capacity decision is exposed before attribution is qualified. */
final class FailClosedObjectStorageUsageReader implements ObjectStorageUsageReader
{
    public function forContext(
        CanonicalIdentifier $context,
        CanonicalIdentifier $actor,
        string $reason,
    ): ObjectStorageUsageSnapshot {
        throw new InvalidArgumentException('Object storage usage attribution unavailable.');
    }
}

<?php

declare(strict_types=1);

namespace App\Application\Storage;

use App\Shared\Identity\CanonicalIdentifier;

/** Combines independently attributable file and database usage without substituting physical infrastructure metrics. */
final readonly class DatabaseObjectStorageUsageReader implements ObjectStorageUsageReader
{
    public function __construct(
        private ObjectStorageLogicalFileUsageReader $files,
        private ObjectStorageLogicalDatabaseUsageReader $database,
    ) {}

    public function forContext(
        CanonicalIdentifier $context,
        CanonicalIdentifier $actor,
        string $reason,
    ): ObjectStorageUsageSnapshot {
        return new ObjectStorageUsageSnapshot(
            $this->files->forContext($context, $actor, $reason),
            $this->database->forContext($context, $actor, $reason),
        );
    }
}

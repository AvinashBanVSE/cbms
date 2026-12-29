<?php

declare(strict_types=1);

namespace App\Application\Storage;

use App\Shared\Identity\CanonicalIdentifier;
use InvalidArgumentException;

/**
 * Adapts an authoritative logical measurement producer to the aggregate usage
 * contract. The producer owns measurement; this class only enforces exact
 * context binding and the existing usage authorization boundary.
 */
final readonly class DatabaseObjectStorageLogicalDatabaseUsageReader implements ObjectStorageLogicalDatabaseUsageReader
{
    public function __construct(
        private ObjectStorageLogicalDatabaseUsageEvidenceProvider $evidence,
        private ObjectStorageUsageAccessAuthorizer $access,
    ) {}

    public function forContext(
        CanonicalIdentifier $context,
        CanonicalIdentifier $actor,
        string $reason,
    ): int {
        if ($reason === '' || $reason !== trim($reason) || strlen($reason) > 500) {
            throw new InvalidArgumentException('Object storage operation reason unavailable.');
        }
        $this->access->authorize($context, $actor, $reason);
        $measurement = $this->evidence->evidenceForContext($context, $actor, $reason);
        if ($measurement->context->value !== $context->value) {
            throw new InvalidArgumentException('Object storage logical database measurement context mismatch.');
        }

        return $measurement->logicalBytes;
    }
}

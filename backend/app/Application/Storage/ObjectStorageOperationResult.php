<?php

declare(strict_types=1);

namespace App\Application\Storage;

use App\Shared\Identity\CanonicalIdentifier;
use InvalidArgumentException;

/** Non-secret, provider-neutral operation evidence. */
final readonly class ObjectStorageOperationResult
{
    public function __construct(
        public ObjectStorageOperationState $state,
        public ObjectStorageReference $reference,
        public CanonicalIdentifier $operationId,
        public ?string $versionReference = null,
        public ?string $evidenceReference = null,
    ) {
        foreach ([$versionReference, $evidenceReference] as $value) {
            if ($value !== null && preg_match('/^[a-zA-Z0-9][a-zA-Z0-9_.:@-]{0,149}$/D', $value) !== 1) {
                throw new InvalidArgumentException('Object storage operation evidence unavailable.');
            }
        }
    }
}

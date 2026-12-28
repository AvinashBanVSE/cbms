<?php

declare(strict_types=1);

namespace App\Application\Storage;

use App\Shared\Identity\CanonicalIdentifier;
use InvalidArgumentException;

/** Exact access intent; an object reference or provider locator is not authority. */
final readonly class ObjectStorageAccessRequest
{
    public function __construct(
        public ObjectStorageReference $reference,
        public CanonicalIdentifier $actor,
        public CanonicalIdentifier $context,
        public string $purpose,
    ) {
        if (preg_match('/^[a-z][a-z0-9_.-]{1,99}$/D', $purpose) !== 1) {
            throw new InvalidArgumentException('Object storage access purpose unavailable.');
        }
    }
}

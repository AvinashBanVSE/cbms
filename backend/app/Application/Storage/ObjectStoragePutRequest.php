<?php

declare(strict_types=1);

namespace App\Application\Storage;

use InvalidArgumentException;

/**
 * Non-secret metadata required at the storage boundary. The payload is kept
 * outside this value object so it cannot accidentally appear in logs,
 * evidence or ordinary projections.
 */
final readonly class ObjectStoragePutRequest
{
    public function __construct(
        public ObjectStorageReference $reference,
        public ObjectStorageObjectKind $kind,
        public int $contentLength,
        public string $sha256,
        public string $formatVersion,
        public bool $encrypted,
        public ?string $encryptionKeyReference = null,
    ) {
        if ($contentLength < 0 || preg_match('/^[a-f0-9]{64}$/D', $sha256) !== 1
            || preg_match('/^[a-z][a-z0-9_.-]{0,49}$/D', $formatVersion) !== 1) {
            throw new InvalidArgumentException('Object storage metadata unavailable.');
        }
        if ($encrypted && ($encryptionKeyReference === null
            || preg_match('/^[a-zA-Z0-9][a-zA-Z0-9_.:@-]{0,149}$/D', $encryptionKeyReference) !== 1)) {
            throw new InvalidArgumentException('Encrypted object storage requires a protected key reference.');
        }
        if ($encryptionKeyReference !== null
            && preg_match('/^[a-zA-Z0-9][a-zA-Z0-9_.:@-]{0,149}$/D', $encryptionKeyReference) !== 1) {
            throw new InvalidArgumentException('Object storage key reference unavailable.');
        }
    }
}

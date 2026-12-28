<?php

declare(strict_types=1);

namespace App\Application\Storage;

use App\Shared\Identity\CanonicalIdentifier;

/**
 * Non-secret metadata for one immutable object version. Physical locations,
 * payloads and provider responses are deliberately outside this projection.
 */
final readonly class ObjectStorageMetadataVersion
{
    public function __construct(
        public CanonicalIdentifier $id,
        public ?CanonicalIdentifier $operationId,
        public int $number,
        public ?ObjectStorageFileName $fileName,
        public int $contentLength,
        public string $sha256,
        public string $formatVersion,
        public bool $encrypted,
        public ?string $encryptionKeyReference,
        public ObjectStorageOperationState $operationState,
        public ObjectStorageContentScanState $scanState,
        public ?string $versionReference,
        public ?string $evidenceReference,
    ) {}
}

<?php

declare(strict_types=1);

namespace App\Application\Storage;

use App\Shared\Identity\CanonicalIdentifier;

/** Protected, metadata-only view of a registered storage object. */
final readonly class ObjectStorageMetadataSnapshot
{
    public function __construct(
        public CanonicalIdentifier $id,
        public ObjectStorageReference $reference,
        public ObjectStorageLogicalReference $logicalReference,
        public ObjectStorageObjectKind $kind,
        public string $contextKind,
        public CanonicalIdentifier $context,
        public int $currentVersion,
        public ?ObjectStorageMetadataVersion $latestVersion,
    ) {}
}

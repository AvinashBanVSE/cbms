<?php

declare(strict_types=1);

namespace App\Application\Storage;

use App\Shared\Identity\CanonicalIdentifier;
use InvalidArgumentException;

/** Durable metadata is unavailable until its schema, owner and writer are qualified. */
final class FailClosedObjectStorageMetadataRepository implements ObjectStorageMetadataRepository
{
    /** @return list<ObjectStorageMetadataVersion> */
    public function history(
        ObjectStorageReference $reference,
        CanonicalIdentifier $context,
        CanonicalIdentifier $actor,
        string $reason,
    ): array {
        throw new InvalidArgumentException('Object storage metadata persistence unavailable.');
    }

    public function inspect(
        ObjectStorageReference $reference,
        CanonicalIdentifier $context,
        CanonicalIdentifier $actor,
        string $reason,
    ): ObjectStorageMetadataSnapshot {
        throw new InvalidArgumentException('Object storage metadata persistence unavailable.');
    }

    public function registerObject(
        ObjectStorageReference $reference,
        ObjectStorageObjectKind $kind,
        string $contextKind,
        CanonicalIdentifier $context,
        CanonicalIdentifier $actor,
        string $reason,
    ): CanonicalIdentifier {
        throw new InvalidArgumentException('Object storage metadata persistence unavailable.');
    }

    public function appendVersion(
        ObjectStorageReference $reference,
        ObjectStoragePutRequest $request,
        ObjectStorageOperationResult $operation,
        ObjectStorageContentScanResult $scan,
        ?ObjectStorageFileName $fileName,
        CanonicalIdentifier $context,
        CanonicalIdentifier $actor,
        string $reason,
    ): int {
        throw new InvalidArgumentException('Object storage version persistence unavailable.');
    }
}

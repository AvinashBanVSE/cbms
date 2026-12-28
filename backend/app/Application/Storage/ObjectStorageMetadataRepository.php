<?php

declare(strict_types=1);

namespace App\Application\Storage;

use App\Shared\Identity\CanonicalIdentifier;

/**
 * Non-serving metadata persistence boundary. Implementations own the durable
 * object/version catalogue and must keep provider locators out of ordinary
 * projections.
 */
interface ObjectStorageMetadataRepository
{
    public function reconcileVersion(
        ObjectStorageReference $reference,
        int $version,
        ObjectStorageOperationResult $result,
        CanonicalIdentifier $context,
        CanonicalIdentifier $actor,
        string $reason,
    ): void;

    /** @return list<ObjectStorageMetadataVersion> */
    public function history(
        ObjectStorageReference $reference,
        CanonicalIdentifier $context,
        CanonicalIdentifier $actor,
        string $reason,
    ): array;

    public function inspect(
        ObjectStorageReference $reference,
        CanonicalIdentifier $context,
        CanonicalIdentifier $actor,
        string $reason,
    ): ObjectStorageMetadataSnapshot;

    public function registerObject(
        ObjectStorageReference $reference,
        ObjectStorageObjectKind $kind,
        string $contextKind,
        CanonicalIdentifier $context,
        CanonicalIdentifier $actor,
        string $reason,
        ?ObjectStorageLogicalReference $logicalReference = null,
    ): CanonicalIdentifier;

    public function appendVersion(
        ObjectStorageReference $reference,
        ObjectStoragePutRequest $request,
        ObjectStorageOperationResult $operation,
        ObjectStorageContentScanResult $scan,
        ?ObjectStorageFileName $fileName,
        CanonicalIdentifier $context,
        CanonicalIdentifier $actor,
        string $reason,
    ): int;
}

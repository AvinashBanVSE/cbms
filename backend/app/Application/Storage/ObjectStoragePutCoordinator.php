<?php

declare(strict_types=1);

namespace App\Application\Storage;

use InvalidArgumentException;

/**
 * Coordinates provider-neutral object creation after access and content
 * validation. The payload remains outside this boundary; only the typed
 * storage metadata and scanner evidence cross it.
 */
final readonly class ObjectStoragePutCoordinator
{
    public function __construct(
        private ObjectStorageAdapter $adapter,
        private ObjectStorageAccessAuthorizer $access,
        private ObjectStorageContentScanner $scanner,
        private ObjectStorageCapabilityGuard $capabilities,
    ) {}

    public function put(
        ObjectStorageAccessRequest $accessRequest,
        ObjectStoragePutRequest $request,
        ObjectStorageFileName $fileName,
        string $declaredMediaType,
    ): ObjectStorageOperationResult {
        if ($accessRequest->reference->key() !== $request->reference->key()) {
            throw new InvalidArgumentException('Object storage write reference mismatch.');
        }
        if ($declaredMediaType === '' || trim($declaredMediaType) !== $declaredMediaType
            || str_contains($declaredMediaType, "\0") || mb_strlen($declaredMediaType) > 255) {
            throw new InvalidArgumentException('Object storage media type unavailable.');
        }

        $this->access->authorize($accessRequest);
        $required = [
            ObjectStorageCapability::Create,
            ObjectStorageCapability::Integrity,
            ObjectStorageCapability::OutcomeReconciliation,
        ];
        if ($request->encrypted) {
            $required[] = ObjectStorageCapability::Encryption;
        }
        if ($request->kind === ObjectStorageObjectKind::Archive) {
            $required[] = ObjectStorageCapability::LifecycleRestrictions;
            $required[] = ObjectStorageCapability::RetentionHold;
        }
        $this->capabilities->require($this->adapter->definition(), $required);

        $scan = $this->scanner->scan(
            $request->reference,
            $fileName,
            $declaredMediaType,
            $request->contentLength,
            $request->sha256,
        );
        if ($scan->state !== ObjectStorageContentScanState::Passed) {
            throw new InvalidArgumentException('Object storage content validation unavailable.');
        }

        $result = $this->adapter->put($request);
        $this->assertReference($request, $result);
        if ($result->state === ObjectStorageOperationState::Uncertain) {
            $result = $this->adapter->reconcile($request->reference);
            $this->assertReference($request, $result);
        }
        if ($result->state !== ObjectStorageOperationState::Committed) {
            throw new InvalidArgumentException('Object storage write unavailable.');
        }

        return $result;
    }

    private function assertReference(ObjectStoragePutRequest $request, ObjectStorageOperationResult $result): void
    {
        if ($result->reference->key() !== $request->reference->key()) {
            throw new InvalidArgumentException('Object storage write reference mismatch.');
        }
    }
}

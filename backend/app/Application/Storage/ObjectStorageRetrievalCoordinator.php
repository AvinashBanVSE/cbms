<?php

declare(strict_types=1);

namespace App\Application\Storage;

use InvalidArgumentException;

/**
 * Coordinates the provider-neutral retrieval boundary.
 *
 * Retrieval is admitted only after current access authorization and the
 * adapter's declared capabilities are checked. An uncertain provider result
 * is reconciled once and never treated as a successful read by inference.
 * This coordinator does not expose a route or turn storage availability into
 * authority.
 */
final readonly class ObjectStorageRetrievalCoordinator
{
    public function __construct(
        private ObjectStorageAdapter $adapter,
        private ObjectStorageAccessAuthorizer $access,
        private ObjectStorageCapabilityGuard $capabilities,
    ) {}

    public function retrieve(ObjectStorageAccessRequest $request): ObjectStorageOperationResult
    {
        $this->access->authorize($request);
        $this->capabilities->require($this->adapter->definition(), [
            ObjectStorageCapability::Retrieve,
            ObjectStorageCapability::Integrity,
            ObjectStorageCapability::OutcomeReconciliation,
        ]);

        $result = $this->adapter->inspect($request->reference);
        $this->assertReference($request, $result);

        if ($result->state === ObjectStorageOperationState::Uncertain) {
            $result = $this->adapter->reconcile($request->reference);
            $this->assertReference($request, $result);
        }

        if ($result->state !== ObjectStorageOperationState::Committed) {
            throw new InvalidArgumentException('Object storage retrieval unavailable.');
        }

        return $result;
    }

    private function assertReference(
        ObjectStorageAccessRequest $request,
        ObjectStorageOperationResult $result,
    ): void {
        if ($result->reference->key() !== $request->reference->key()) {
            throw new InvalidArgumentException('Object storage retrieval reference mismatch.');
        }
    }
}

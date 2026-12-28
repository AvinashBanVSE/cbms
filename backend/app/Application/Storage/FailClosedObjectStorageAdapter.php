<?php

declare(strict_types=1);

namespace App\Application\Storage;

use InvalidArgumentException;

/** Default composition: no unqualified storage provider can serve or mutate objects. */
final class FailClosedObjectStorageAdapter implements ObjectStorageAdapter
{
    public function definition(): ObjectStorageAdapterDefinition
    {
        // The empty capability set is represented by no operational adapter;
        // this definition is intentionally not used to authorize any operation.
        throw new InvalidArgumentException('Object storage adapter unavailable.');
    }

    public function put(ObjectStoragePutRequest $request): ObjectStorageOperationResult
    {
        throw new InvalidArgumentException('Object storage write unavailable.');
    }

    public function inspect(ObjectStorageReference $reference): ObjectStorageOperationResult
    {
        throw new InvalidArgumentException('Object storage read unavailable.');
    }

    public function reconcile(ObjectStorageReference $reference): ObjectStorageOperationResult
    {
        throw new InvalidArgumentException('Object storage reconciliation unavailable.');
    }

    public function remove(ObjectStorageReference $reference): ObjectStorageOperationResult
    {
        throw new InvalidArgumentException('Object storage removal unavailable.');
    }
}

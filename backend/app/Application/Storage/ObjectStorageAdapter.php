<?php

declare(strict_types=1);

namespace App\Application\Storage;

/**
 * Provider-neutral object-storage boundary. Implementations must reconcile
 * uncertain provider outcomes before reporting a completed mutation.
 */
interface ObjectStorageAdapter
{
    public function definition(): ObjectStorageAdapterDefinition;

    public function put(ObjectStoragePutRequest $request): ObjectStorageOperationResult;

    public function inspect(ObjectStorageReference $reference): ObjectStorageOperationResult;

    public function reconcile(ObjectStorageReference $reference): ObjectStorageOperationResult;

    public function remove(ObjectStorageReference $reference): ObjectStorageOperationResult;
}

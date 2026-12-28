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

    /** @return array{status:string,reference:string,version:?string} */
    public function put(ObjectStoragePutRequest $request): array;

    /** @return array{status:string,reference:string,version:?string} */
    public function inspect(ObjectStorageReference $reference): array;

    /** @return array{status:string,reference:string,version:?string} */
    public function reconcile(ObjectStorageReference $reference): array;

    /** @return array{status:string,reference:string,version:?string} */
    public function remove(ObjectStorageReference $reference): array;
}

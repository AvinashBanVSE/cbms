<?php

declare(strict_types=1);

namespace App\Application\Storage;

/**
 * Protected access boundary. Implementations must re-evaluate current
 * authorization, context, clearance, retention/hold and object state before
 * every read; storage availability never grants access.
 */
interface ObjectStorageAccessAuthorizer
{
    public function authorize(ObjectStorageAccessRequest $request): void;
}

<?php

declare(strict_types=1);

namespace App\Application\Storage;

use InvalidArgumentException;

/** No object read or download is admitted until the owning authorization path is qualified. */
final class FailClosedObjectStorageAccessAuthorizer implements ObjectStorageAccessAuthorizer
{
    public function authorize(ObjectStorageAccessRequest $request): void
    {
        throw new InvalidArgumentException('Object storage access authorization unavailable.');
    }
}

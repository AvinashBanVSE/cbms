<?php

declare(strict_types=1);

namespace App\Application\Installation;

use App\Shared\Identity\CanonicalIdentifier;

/** Protected-console adapter contract; it does not create or grant console authority. */
interface ProtectedConsoleSessionRevocationContract
{
    public function revoke(CanonicalIdentifier $target, string $requestKey, string $reason): string;
}

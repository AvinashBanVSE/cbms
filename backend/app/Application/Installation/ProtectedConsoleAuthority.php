<?php

declare(strict_types=1);

namespace App\Application\Installation;

use App\Shared\Identity\CanonicalIdentifier;

/** Qualified GF-05B console adapter verifies operator, transport, target, purpose and authorization. */
interface ProtectedConsoleAuthority
{
    public function assertAuthorized(CanonicalIdentifier $target, ProtectedConsolePurpose $purpose): void;
}

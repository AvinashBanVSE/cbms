<?php

declare(strict_types=1);

namespace App\Application\Installation;

use App\Shared\Identity\CanonicalIdentifier;

/** GF-05C console integration verifies the intended person and records secret-free disclosure. */
interface ProtectedOwnerHandover
{
    public function assertVerifiedSubject(CanonicalIdentifier $target, CanonicalIdentifier $account): void;

    public function recordAuthorizedDisclosure(CanonicalIdentifier $target, CanonicalIdentifier $account): void;
}

<?php

declare(strict_types=1);

namespace App\Application\Installation;

use App\Shared\Identity\CanonicalIdentifier;

/** Protected-console confirmation supplies the non-secret operator reference for the durable audit. */
interface ProtectedOwnerSessionRevocationEffects
{
    public function confirm(CanonicalIdentifier $target, CanonicalIdentifier $account, string $reason): string;
}

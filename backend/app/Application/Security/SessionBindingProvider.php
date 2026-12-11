<?php

declare(strict_types=1);

namespace App\Application\Security;

use App\Shared\Identity\CanonicalIdentifier;

/** The owning ingress/device operation supplies qualified current facts, with no default adapter. */
interface SessionBindingProvider
{
    public function current(CanonicalIdentifier $account, string $kind, string $business): ?SessionBinding;
}

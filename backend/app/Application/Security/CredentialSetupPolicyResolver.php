<?php

declare(strict_types=1);

namespace App\Application\Security;

use App\Shared\Identity\CanonicalIdentifier;

/** Resolves the canonical setup mode and channel for an exact account context. */
interface CredentialSetupPolicyResolver
{
    /** @return array{mode:string, channel:string} */
    public function resolveOrdinarySetup(CanonicalIdentifier $scope): array;
}

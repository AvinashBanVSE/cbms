<?php

declare(strict_types=1);

namespace App\Application\Security;

use App\Shared\Identity\CanonicalIdentifier;

/** Resolves the current canonical password policy for an exact account context. */
interface PasswordPolicyResolver
{
    public function passwordPolicy(CanonicalIdentifier $scope, bool $protectedOwner = false): PasswordPolicy;
}

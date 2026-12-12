<?php

declare(strict_types=1);

namespace App\Application\Security;

use App\Shared\Identity\CanonicalIdentifier;

/** Resolves the current canonical mandatory MFA policy for an exact account context. */
interface MandatoryMfaPolicyResolver
{
    public function mandatoryMfa(CanonicalIdentifier $scope): bool;
}

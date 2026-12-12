<?php

declare(strict_types=1);

namespace App\Application\Security;

use App\Shared\Identity\CanonicalIdentifier;

/** Resolves Main Portal-governed TOTP challenge attempt and window controls. */
interface TotpChallengePolicyResolver
{
    /** @return array{attempts:int, windowSeconds:int} */
    public function limits(CanonicalIdentifier $scope): array;
}

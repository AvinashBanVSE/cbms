<?php

declare(strict_types=1);

namespace App\Application\Security;

use App\Shared\Identity\CanonicalIdentifier;

/** Resolves the governed validity of one restricted initial-setup session. */
interface SetupSessionValidityResolver
{
    public function minutes(CanonicalIdentifier $scope): int;
}

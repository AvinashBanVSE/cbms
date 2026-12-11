<?php

declare(strict_types=1);

namespace App\Application\Authorization;

use App\Shared\Identity\CanonicalIdentifier;

/** Effective policy, credential admission dependencies and exact independent recovery route. */
interface AdministrativePathReadiness
{
    public function mandatoryMfa(CanonicalIdentifier $account): bool;

    /** Check current qualified ingress, delivery/target eligibility and applicable approval path. */
    public function ordinaryRecoveryAvailable(CanonicalIdentifier $actor, CanonicalIdentifier $subject): bool;

    public function protectedConsoleAvailable(CanonicalIdentifier $owner): bool;
}

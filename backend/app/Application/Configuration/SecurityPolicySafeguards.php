<?php

declare(strict_types=1);

namespace App\Application\Configuration;

use App\Application\Authorization\EffectiveGrant;
use App\Application\Authorization\RoleOwner;
use App\Application\Execution\TrustedContext;
use App\Shared\Identity\CanonicalIdentifier;

/** Qualified proof, clearance and approval boundary; no serving default is provided. */
interface SecurityPolicySafeguards
{
    /** @return array{proof: CanonicalIdentifier, approval: ?CanonicalIdentifier} */
    public function verifyAndConsume(
        TrustedContext $actor,
        CanonicalIdentifier $session,
        SecurityPolicyOperation $operation,
        RoleOwner $target,
        string $fingerprint,
        EffectiveGrant $grant,
        CanonicalIdentifier $attempt,
    ): array;
}

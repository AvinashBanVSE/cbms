<?php

declare(strict_types=1);

namespace App\Application\Configuration;

use App\Application\Authorization\EffectiveGrant;
use App\Application\Authorization\RoleOwner;
use App\Application\Execution\TrustedContext;
use App\Application\Security\SessionAdministrationProof;
use App\Shared\Identity\CanonicalIdentifier;
use SensitiveParameter;

/** Qualified proof, clearance and approval boundary; no serving default is provided. */
interface SecurityPolicySafeguards
{
    /** Require fresh current factors before a committed idempotent replay can return its prior outcome. */
    public function assertFreshProof(TrustedContext $actor, CanonicalIdentifier $session,
        #[SensitiveParameter] string $secret, #[SensitiveParameter] SessionAdministrationProof $freshProof): void;

    /** @return array{proof: CanonicalIdentifier, approval: ?CanonicalIdentifier} */
    public function verifyAndConsume(
        TrustedContext $actor,
        CanonicalIdentifier $session,
        #[SensitiveParameter] string $secret,
        SecurityPolicyOperation $operation,
        #[SensitiveParameter] SessionAdministrationProof $freshProof,
        RoleOwner $target,
        string $fingerprint,
        EffectiveGrant $grant,
        CanonicalIdentifier $attempt,
    ): array;
}

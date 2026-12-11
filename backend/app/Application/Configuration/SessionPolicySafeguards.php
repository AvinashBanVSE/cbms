<?php

declare(strict_types=1);

namespace App\Application\Configuration;

use App\Application\Authorization\EffectiveGrant;
use App\Application\Authorization\RoleOwner;
use App\Application\Execution\TrustedContext;
use App\Shared\Identity\CanonicalIdentifier;

/** Qualified GF-04B–D integration. The application provides no default implementation. */
interface SessionPolicySafeguards
{
    /**
     * In the owning transaction, require applicable clearance and current operation readiness.
     * Validate and consume fresh password and applicable MFA proof (within five minutes),
     * bound to the account, session, host/client, exact operation, target and change fingerprint.
     * Require and bind any configured approval to the same attempt. Only a qualified decision
     * that approval does not apply may return a null approval reference. Return opaque evidence
     * references only. Fail closed on absent or unqualified prerequisites; perform no external I/O.
     *
     * @return array{proof: CanonicalIdentifier, approval: ?CanonicalIdentifier}
     */
    public function verifyAndConsume(
        TrustedContext $actor,
        CanonicalIdentifier $session,
        SessionPolicyOperation $operation,
        RoleOwner $target,
        string $fingerprint,
        EffectiveGrant $grant,
        CanonicalIdentifier $attempt,
    ): array;
}

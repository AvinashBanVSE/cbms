<?php

declare(strict_types=1);

namespace App\Application\Security;

use App\Application\Execution\TrustedContext;
use App\Shared\Identity\CanonicalIdentifier;
use SensitiveParameter;

/** No default implementation: unqualified session administration remains non-serving. */
interface SessionAdministrationSafeguards
{
    /**
     * The owning operation has already verified the actor's fresh password and applicable MFA
     * against the current session in this transaction. In the owning transaction, bind the proof
     * result to this exact actor, session, operation, account, explicit target snapshot, host/client,
     * confirmation, reason, fingerprint and attempt. Bulk preview evidence must bind the exact selected records and generations.
     * Verify exact development operation and reviewer bindings, current operation readiness, the
     * approved operation-specific batch bound, applicable approval and clearance. Both registered
     * administrative Session revocation operations are core security operations; ordinary
     * subscription entitlement is explicitly not applicable under Master §14.4. Do not resolve,
     * require, or manufacture a commercial entitlement decision for them.
     * Reject if no current qualified bound exists. Bulk
     * revocation additionally requires qualified explicit risk confirmation. Return references
     * only; no external I/O. A null approval means a qualified decision found none applicable.
     *
     * @param  non-empty-list<SessionAdministrationTarget>  $targets
     * @param  array{target_count: int}  $conditionFacts  Server-resolved exact locked selection; evaluate only against the operation’s registered parameters.
     * @return array{proof: CanonicalIdentifier, approval: ?CanonicalIdentifier, riskConfirmation: ?CanonicalIdentifier}
     */
    public function verifyAndConsume(
        TrustedContext $actor,
        CanonicalIdentifier $session,
        #[SensitiveParameter] string $secret,
        SessionAdministrationOperation $operation,
        CanonicalIdentifier $account,
        array $targets,
        CanonicalIdentifier $confirmation,
        ?CanonicalIdentifier $preview,
        string $reason,
        string $fingerprint,
        CanonicalIdentifier $attempt,
        array $conditionFacts,
    ): array;

    /**
     * Validate per-target outcomes against consumed safeguards. SessionAdministrationHistory is the sole history writer;
     * the owning operation captures registered events from these actual outcomes; no external I/O is permitted.
     *
     * @param  array{proof: CanonicalIdentifier, approval: ?CanonicalIdentifier, riskConfirmation: ?CanonicalIdentifier}  $evidence
     * @param  list<array{session: string, outcome: string, expected_generation: int, actual_generation: int}>  $outcomes
     */
    public function validateOutcomes(
        TrustedContext $actor,
        CanonicalIdentifier $account,
        SessionAdministrationOperation $operation,
        CanonicalIdentifier $attempt,
        array $evidence,
        array $outcomes,
        string $reason,
    ): void;
}

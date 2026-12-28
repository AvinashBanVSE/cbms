<?php

declare(strict_types=1);

namespace App\Application\Support;

use App\Application\Authorization\AuthorityChangeGuard;
use App\Shared\Identity\CanonicalIdentifier;

/** Applies central authority and exact problem binding before problem mutation. */
final readonly class AuthorizedSupportProblemOperations
{
    public function __construct(
        private SupportProblemLedger $ledger,
        private AuthorityChangeGuard $authority,
    ) {}

    public function create(
        CanonicalIdentifier $problem,
        string $problemReference,
        string $affectedScopeReference,
        string $summary,
        string $currentUpdate,
        CanonicalIdentifier $coordinator,
        string $idempotencyKey,
        CanonicalIdentifier $actor,
        string $reason,
    ): void {
        $this->authority->verify('support_problems.create', $actor, [], [
            'record_family' => 'support', 'record_type' => 'support_problem', 'record_id' => $problem->value,
            'problem_reference' => $problemReference, 'affected_scope_reference' => $affectedScopeReference,
            'state' => SupportProblemState::Identified->value, 'revision' => 1,
        ], $reason);
        $this->ledger->materializeIdentified(
            $problem, $problemReference, $affectedScopeReference, $summary,
            $currentUpdate, $coordinator, $idempotencyKey, $actor, $reason,
        );
    }

    public function transition(
        CanonicalIdentifier $problem,
        int $expectedRevision,
        SupportProblemState $next,
        string $currentUpdate,
        ?string $rootCause,
        string $evidenceReference,
        CanonicalIdentifier $actor,
        string $reason,
    ): int {
        $before = $this->ledger->snapshot($problem);
        $this->authority->verify('support_problems.transition', $actor, $before, [
            ...$before, 'state' => $next->value, 'revision' => $expectedRevision + 1,
            'evidence_reference' => $evidenceReference,
        ], $reason);

        return $this->ledger->transition(
            $problem, $expectedRevision, $next, $currentUpdate, $rootCause,
            $evidenceReference, $actor, $reason,
        );
    }
}

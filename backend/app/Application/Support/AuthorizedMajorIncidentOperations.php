<?php

declare(strict_types=1);

namespace App\Application\Support;

use App\Application\Authorization\AuthorityChangeGuard;
use App\Shared\Identity\CanonicalIdentifier;

/** Applies central authority and exact incident binding before incident mutation. */
final readonly class AuthorizedMajorIncidentOperations
{
    public function __construct(
        private MajorIncidentLedger $ledger,
        private AuthorityChangeGuard $authority,
    ) {}

    public function create(
        CanonicalIdentifier $incident,
        string $incidentReference,
        string $affectedScopeReference,
        string $severity,
        string $summary,
        string $sanitizedUpdate,
        CanonicalIdentifier $coordinator,
        string $idempotencyKey,
        CanonicalIdentifier $actor,
        string $reason,
    ): void {
        $this->authority->verify('support_major_incidents.create', $actor, [], [
            'record_family' => 'support', 'record_type' => 'major_incident', 'record_id' => $incident->value,
            'incident_reference' => $incidentReference, 'affected_scope_reference' => $affectedScopeReference,
            'severity' => $severity, 'state' => MajorIncidentState::Reported->value, 'revision' => 1,
        ], $reason);
        $this->ledger->materializeReported(
            $incident, $incidentReference, $affectedScopeReference, $severity, $summary,
            $sanitizedUpdate, $coordinator, $idempotencyKey, $actor, $reason,
        );
    }

    public function transition(
        CanonicalIdentifier $incident,
        int $expectedRevision,
        MajorIncidentState $next,
        string $sanitizedUpdate,
        string $evidenceReference,
        CanonicalIdentifier $actor,
        string $reason,
    ): int {
        $before = $this->ledger->snapshot($incident);
        $this->authority->verify('support_major_incidents.transition', $actor, $before, [
            ...$before, 'state' => $next->value, 'revision' => $expectedRevision + 1,
            'evidence_reference' => $evidenceReference,
        ], $reason);

        return $this->ledger->transition(
            $incident, $expectedRevision, $next, $sanitizedUpdate, $evidenceReference, $actor, $reason,
        );
    }
}

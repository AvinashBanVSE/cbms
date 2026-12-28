<?php

declare(strict_types=1);

namespace App\Application\Support;

use App\Application\Authorization\AuthorityChangeGuard;
use App\Shared\Identity\CanonicalIdentifier;

/** Applies central authority before an escalation is created or transitions state. */
final readonly class AuthorizedSupportEscalationOperations
{
    public function __construct(
        private SupportEscalationLedger $ledger,
        private AuthorityChangeGuard $authority,
    ) {}

    public function create(
        CanonicalIdentifier $escalation,
        string $escalationReference,
        CanonicalIdentifier $sourceTicket,
        string $purpose,
        string $senderReference,
        string $receivingDeskReference,
        string $authorizedPayload,
        string $idempotencyKey,
        CanonicalIdentifier $actor,
        string $reason,
    ): void {
        $this->authority->verify('support_escalations.create', $actor, [], [
            'record_family' => 'support', 'record_type' => 'support_escalation',
            'record_id' => $escalation->value, 'escalation_reference' => $escalationReference,
            'source_ticket_id' => $sourceTicket->value, 'purpose' => $purpose,
            'sender_reference' => $senderReference, 'receiving_desk_reference' => $receivingDeskReference,
            'state' => SupportEscalationState::Pending->value, 'revision' => 1,
        ], $reason);
        $this->ledger->create(
            $escalation, $escalationReference, $sourceTicket, $purpose, $senderReference,
            $receivingDeskReference, $authorizedPayload, $idempotencyKey, $actor, $reason,
        );
    }

    public function transition(
        CanonicalIdentifier $escalation,
        int $expectedRevision,
        SupportEscalationState $next,
        CanonicalIdentifier $actor,
        string $reason,
    ): int {
        $before = $this->ledger->snapshot($escalation);
        $this->authority->verify('support_escalations.transition', $actor, $before, [
            ...$before, 'state' => $next->value, 'revision' => $expectedRevision + 1,
        ], $reason);

        return $this->ledger->transition($escalation, $expectedRevision, $next, $actor, $reason);
    }
}

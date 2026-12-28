<?php

declare(strict_types=1);

namespace App\Application\Support;

use App\Application\Authorization\AuthorityChangeGuard;
use App\Shared\Identity\CanonicalIdentifier;

/** Applies central authority before participant grants, revocations or reads. */
final readonly class AuthorizedSupportParticipantOperations
{
    public function __construct(
        private SupportParticipantLedger $ledger,
        private SupportTicketLedger $tickets,
        private AuthorityChangeGuard $authority,
    ) {}

    public function add(
        CanonicalIdentifier $participant,
        CanonicalIdentifier $ticket,
        string $participantReference,
        string $participantRole,
        string $scopeReference,
        string $purpose,
        string $classification,
        string $idempotencyKey,
        CanonicalIdentifier $actor,
        string $reason,
    ): CanonicalIdentifier {
        $before = $this->tickets->snapshot($ticket);
        $this->authority->verify('support_participants.add', $actor, $before, [
            ...$before, 'record_family' => 'support', 'record_type' => 'support_ticket_participant',
            'record_id' => $participant->value, 'ticket_id' => $ticket->value,
            'participant_reference' => $participantReference, 'participant_role' => $participantRole,
            'scope_reference' => $scopeReference, 'purpose' => $purpose, 'classification' => $classification,
        ], $reason);

        return $this->ledger->add(
            $participant, $ticket, $participantReference, $participantRole, $scopeReference,
            $purpose, $classification, $idempotencyKey, $actor, $reason,
        );
    }

    public function revoke(CanonicalIdentifier $participant, int $expectedRevision,
        CanonicalIdentifier $actor, string $reason): int
    {
        $before = $this->ledger->snapshot($participant);
        $this->authority->verify('support_participants.revoke', $actor, $before, [
            ...$before, 'revoked_at' => now()->toISOString(), 'revision' => $expectedRevision + 1,
        ], $reason);

        return $this->ledger->revoke($participant, $expectedRevision, $actor, $reason);
    }

    /** @return array<string,string|int|null> */
    public function assertCurrent(CanonicalIdentifier $participant, CanonicalIdentifier $ticket,
        string $participantReference, string $purpose, CanonicalIdentifier $actor, string $reason): array
    {
        $before = $this->ledger->snapshot($participant);
        $this->authority->verify('support_participants.read', $actor, $before, [
            ...$before, 'ticket_id' => $ticket->value, 'participant_reference' => $participantReference,
            'purpose' => $purpose,
        ], $reason);

        return $this->ledger->assertCurrent($participant, $ticket, $participantReference, $purpose);
    }
}

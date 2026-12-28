<?php

declare(strict_types=1);

namespace App\Application\Support;

use App\Application\Authorization\AuthorityChangeGuard;
use App\Shared\Identity\CanonicalIdentifier;

/** Applies central authority and exact ticket binding before responsibility assignment or reassignment. */
final readonly class AuthorizedSupportResponsibilityOperations
{
    public function __construct(
        private SupportResponsibilityLedger $ledger,
        private SupportTicketLedger $tickets,
        private AuthorityChangeGuard $authority,
    ) {}

    public function assign(
        CanonicalIdentifier $responsibility,
        CanonicalIdentifier $ticket,
        int $ticketRevision,
        string $assignmentReference,
        string $deskReference,
        string $queueReference,
        ?string $agentReference,
        string $idempotencyKey,
        CanonicalIdentifier $actor,
        string $reason,
    ): CanonicalIdentifier {
        $ticketSnapshot = $this->tickets->snapshot($ticket);
        $this->authority->verify('support_responsibility.assign', $actor, $ticketSnapshot, [
            'record_family' => 'support', 'record_type' => 'support_ticket_responsibility',
            'record_id' => $responsibility->value, 'ticket_id' => $ticket->value,
            'ticket_revision' => $ticketRevision, 'assignment_reference' => $assignmentReference,
            'desk_reference' => $deskReference, 'queue_reference' => $queueReference,
            'agent_reference' => $agentReference,
        ], $reason);

        return $this->ledger->assign(
            $responsibility, $ticket, $ticketRevision, $assignmentReference,
            $deskReference, $queueReference, $agentReference, $idempotencyKey, $actor, $reason,
        );
    }
}

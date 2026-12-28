<?php

declare(strict_types=1);

namespace App\Application\Support;

use App\Application\Authorization\AuthorityChangeGuard;
use App\Shared\Identity\CanonicalIdentifier;

/** Applies exact ticket/incident/problem snapshots before operational link persistence. */
final readonly class AuthorizedSupportOperationalTicketLinks
{
    public function __construct(
        private SupportOperationalTicketLinkLedger $links,
        private SupportTicketLedger $tickets,
        private MajorIncidentLedger $incidents,
        private SupportProblemLedger $problems,
        private AuthorityChangeGuard $authority,
    ) {}

    public function linkMajorIncident(
        CanonicalIdentifier $link,
        CanonicalIdentifier $ticket,
        int $ticketRevision,
        CanonicalIdentifier $incident,
        string $idempotencyKey,
        CanonicalIdentifier $actor,
        string $reason,
    ): void {
        $ticketSnapshot = $this->tickets->snapshot($ticket);
        $incidentSnapshot = $this->incidents->snapshot($incident);
        $this->authority->verify('support_ticket_links.major_incident', $actor, $ticketSnapshot, [
            'record_family' => 'support', 'record_type' => 'support_ticket_operational_link',
            'record_id' => $link->value, 'ticket_id' => $ticket->value,
            'ticket_revision' => $ticketRevision, 'operational_record_type' => 'major_incident',
            'operational_record_id' => $incident->value, 'incident_state' => $incidentSnapshot['state'] ?? null,
        ], $reason);
        $this->links->linkMajorIncident($link, $ticket, $ticketRevision, $incident, $idempotencyKey, $actor, $reason);
    }

    public function linkProblem(
        CanonicalIdentifier $link,
        CanonicalIdentifier $ticket,
        int $ticketRevision,
        CanonicalIdentifier $problem,
        string $idempotencyKey,
        CanonicalIdentifier $actor,
        string $reason,
    ): void {
        $ticketSnapshot = $this->tickets->snapshot($ticket);
        $problemSnapshot = $this->problems->snapshot($problem);
        $this->authority->verify('support_ticket_links.problem', $actor, $ticketSnapshot, [
            'record_family' => 'support', 'record_type' => 'support_ticket_operational_link',
            'record_id' => $link->value, 'ticket_id' => $ticket->value,
            'ticket_revision' => $ticketRevision, 'operational_record_type' => 'support_problem',
            'operational_record_id' => $problem->value, 'problem_state' => $problemSnapshot['state'] ?? null,
        ], $reason);
        $this->links->linkProblem($link, $ticket, $ticketRevision, $problem, $idempotencyKey, $actor, $reason);
    }
}

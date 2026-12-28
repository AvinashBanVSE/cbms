<?php

declare(strict_types=1);

namespace App\Application\Support;

use App\Application\Authorization\AuthorityChangeGuard;
use App\Shared\Identity\CanonicalIdentifier;

/** Applies central authority and exact Support record binding before durable ticket mutation. */
final readonly class AuthorizedSupportTicketOperations
{
    public function __construct(
        private SupportTicketLedger $ledger,
        private AuthorityChangeGuard $authority,
    ) {}

    public function create(
        CanonicalIdentifier $ticket,
        string $ticketReference,
        string $ticketType,
        string $subject,
        string $description,
        string $requesterReference,
        string $accountContextReference,
        string $scopeReference,
        string $affectedEntityReference,
        string $originalProviderReference,
        string $currentProviderReference,
        string $idempotencyKey,
        CanonicalIdentifier $actor,
        string $reason,
    ): void {
        $this->authority->verify('support_tickets.create', $actor, [], [
            'record_family' => 'support', 'record_type' => 'support_ticket', 'record_id' => $ticket->value,
            'ticket_reference' => $ticketReference, 'ticket_type' => $ticketType,
            'requester_reference' => $requesterReference, 'account_context_reference' => $accountContextReference,
            'scope_reference' => $scopeReference, 'affected_entity_reference' => $affectedEntityReference,
            'original_provider_reference' => $originalProviderReference,
            'current_provider_reference' => $currentProviderReference, 'state' => SupportTicketState::Submitted->value,
            'revision' => 1,
        ], $reason);
        $this->ledger->materializeSubmitted(
            $ticket, $ticketReference, $ticketType, $subject, $description, $requesterReference,
            $accountContextReference, $scopeReference, $affectedEntityReference,
            $originalProviderReference, $currentProviderReference, $idempotencyKey, $actor, $reason,
        );
    }

    public function transition(
        CanonicalIdentifier $ticket,
        int $expectedRevision,
        SupportTicketState $next,
        CanonicalIdentifier $actor,
        string $reason,
    ): int {
        $before = $this->ledger->snapshot($ticket);
        $this->authority->verify('support_tickets.transition', $actor, $before, [
            ...$before, 'state' => $next->value, 'revision' => $expectedRevision + 1,
        ], $reason);

        return $this->ledger->transition($ticket, $expectedRevision, $next, $actor, $reason);
    }
}

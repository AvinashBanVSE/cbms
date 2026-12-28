<?php

declare(strict_types=1);

namespace App\Application\Support;

use App\Application\Authorization\AuthorityChangeGuard;
use App\Shared\Identity\CanonicalIdentifier;

/** Applies exact ticket binding and central authority before appending a conversation projection. */
final readonly class AuthorizedSupportConversationOperations
{
    public function __construct(
        private SupportConversationLedger $ledger,
        private SupportTicketLedger $tickets,
        private AuthorityChangeGuard $authority,
    ) {}

    public function append(
        CanonicalIdentifier $message,
        CanonicalIdentifier $ticket,
        int $ticketRevision,
        string $messageReference,
        SupportConversationProjection $projection,
        string $visibilityContextReference,
        ?string $recipientReference,
        CanonicalIdentifier $author,
        string $body,
        string $idempotencyKey,
        CanonicalIdentifier $actor,
        string $reason,
    ): CanonicalIdentifier {
        $ticketSnapshot = $this->tickets->snapshot($ticket);
        $this->authority->verify('support_conversation.append', $actor, $ticketSnapshot, [
            'record_family' => 'support', 'record_type' => 'support_conversation_message',
            'record_id' => $message->value, 'ticket_id' => $ticket->value,
            'ticket_revision' => $ticketRevision, 'projection' => $projection->value,
            'visibility_context_reference' => $visibilityContextReference,
            'recipient_reference' => $recipientReference, 'author_reference' => $author->value,
        ], $reason);

        return $this->ledger->append(
            $message, $ticket, $ticketRevision, $messageReference, $projection,
            $visibilityContextReference, $recipientReference, $author, $body,
            $idempotencyKey, $actor, $reason,
        );
    }
}

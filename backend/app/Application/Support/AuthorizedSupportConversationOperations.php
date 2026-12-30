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
        private SupportParticipantLedger $participants,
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

    /** Append a customer-visible reply with authorship derived from a current participant record. */
    public function appendReply(
        CanonicalIdentifier $message,
        CanonicalIdentifier $ticket,
        int $ticketRevision,
        string $messageReference,
        string $visibilityContextReference,
        CanonicalIdentifier $participant,
        string $participantReference,
        string $body,
        string $idempotencyKey,
        CanonicalIdentifier $actor,
        string $reason,
    ): CanonicalIdentifier {
        $participantSnapshot = $this->participants->assertCurrent(
            $participant, $ticket, $participantReference, 'support.conversation',
        );
        $authorRole = SupportConversationAuthorRole::fromParticipantRole(
            (string) ($participantSnapshot['participant_role'] ?? ''),
        );
        $ticketSnapshot = $this->tickets->snapshot($ticket);
        $this->authority->verify('support_conversation.reply', $actor, $ticketSnapshot, [
            'record_family' => 'support', 'record_type' => 'support_conversation_message',
            'record_id' => $message->value, 'ticket_id' => $ticket->value,
            'ticket_revision' => $ticketRevision, 'projection' => SupportConversationProjection::CustomerReply->value,
            'visibility_context_reference' => $visibilityContextReference, 'recipient_reference' => null,
            'author_reference' => $participant->value, 'author_participant_id' => $participant->value,
            'author_participant_role' => $authorRole->value, 'author_kind' => $authorRole->name,
            'participant_reference' => $participantSnapshot['participant_reference'] ?? null,
            'participant_scope_reference' => $participantSnapshot['scope_reference'] ?? null,
            'participant_purpose' => $participantSnapshot['purpose'] ?? null,
            'participant_classification' => $participantSnapshot['classification'] ?? null,
            'participant_revision' => $participantSnapshot['revision'] ?? null,
        ], $reason);

        return $this->ledger->append(
            $message, $ticket, $ticketRevision, $messageReference, SupportConversationProjection::CustomerReply,
            $visibilityContextReference, null, $participant, $body, $idempotencyKey, $actor, $reason,
            $participant, $authorRole->value,
        );
    }
}

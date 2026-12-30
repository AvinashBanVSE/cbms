<?php

declare(strict_types=1);

namespace App\Application\Support;

use App\Shared\Database\DatabaseRow;
use App\Shared\Identity\CanonicalIdentifier;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/** Appends exact ticket-bound conversation projections; ordinary operations cannot edit or delete messages. */
final readonly class SupportConversationLedger
{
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
        ?CanonicalIdentifier $authorParticipant = null,
        ?string $authorParticipantRole = null,
    ): CanonicalIdentifier {
        $this->requireTransaction();
        $this->requireReference($messageReference, 80, 'Support message reference is unavailable.');
        $this->requireReference($visibilityContextReference, 150, 'Support message visibility context is unavailable.');
        if ($recipientReference !== null) {
            $this->requireReference($recipientReference, 150, 'Support message recipient is unavailable.');
        }
        if ($projection === SupportConversationProjection::EscalationMessage && $recipientReference === null) {
            throw new InvalidArgumentException('Support escalation message requires an exact recipient.');
        }
        if (($authorParticipant === null) !== ($authorParticipantRole === null)) {
            throw new InvalidArgumentException('Support message author participant binding is unavailable.');
        }
        if ($projection === SupportConversationProjection::CustomerReply
            && ($authorParticipant === null || $author->value !== $authorParticipant->value)) {
            throw new InvalidArgumentException('Customer-visible replies require a matching participant author.');
        }
        if ($projection !== SupportConversationProjection::CustomerReply && $authorParticipant !== null) {
            throw new InvalidArgumentException('Participant authorship binding is limited to customer-visible replies.');
        }
        if ($authorParticipantRole !== null) {
            SupportConversationAuthorRole::fromParticipantRole($authorParticipantRole);
        }
        if ($body === '' || trim($body) !== $body || str_contains($body, "\0")) {
            throw new InvalidArgumentException('Support message body is unavailable.');
        }
        if ($ticketRevision < 1) {
            throw new InvalidArgumentException('Support message ticket revision is unavailable.');
        }
        $this->requireIdempotencyKey($idempotencyKey);
        $this->requireReason($reason);
        $ticketRow = DB::table('support_tickets')->where('id', $ticket->value)->lockForUpdate()->first();
        if ($ticketRow === null || DatabaseRow::integer($ticketRow, 'revision') !== $ticketRevision
            || ! in_array(DatabaseRow::string($ticketRow, 'state'), [
                SupportTicketState::Submitted->value, SupportTicketState::InProgress->value,
                SupportTicketState::AwaitingCustomer->value, SupportTicketState::AwaitingExternal->value,
                SupportTicketState::Resolved->value,
            ], true)) {
            throw new InvalidArgumentException('Support message requires an exact nonterminal ticket revision.');
        }
        if ($authorParticipant !== null) {
            $participantRow = DB::table('support_ticket_participants')->where('id', $authorParticipant->value)
                ->lockForUpdate()->first();
            if ($participantRow === null || DatabaseRow::string($participantRow, 'ticket_id') !== $ticket->value
                || DatabaseRow::string($participantRow, 'purpose') !== 'support.conversation'
                || DatabaseRow::string($participantRow, 'participant_role') !== $authorParticipantRole
                || DatabaseRow::value($participantRow, 'revoked_at') !== null) {
                throw new InvalidArgumentException('Support message author participant is unavailable or revoked.');
            }
        }
        $existing = DB::table('support_ticket_messages')->where('idempotency_key', $idempotencyKey)
            ->lockForUpdate()->first();
        if ($existing !== null) {
            if ($existing->id !== $message->value || $existing->ticket_id !== $ticket->value
                || DatabaseRow::integer($existing, 'ticket_revision') !== $ticketRevision || $existing->message_reference !== $messageReference
                || $existing->projection !== $projection->value || $existing->visibility_context_reference !== $visibilityContextReference
                || $existing->recipient_reference !== $recipientReference || $existing->author_reference !== $author->value
                || $existing->body !== $body
                || ($existing->author_participant_id ?? null) !== $authorParticipant?->value
                || ($existing->author_participant_role ?? null) !== $authorParticipantRole) {
                throw new InvalidArgumentException('Support message idempotency binding conflicts.');
            }

            return $message;
        }
        if (DB::table('support_ticket_messages')->where('id', $message->value)->exists()
            || DB::table('support_ticket_messages')->where('message_reference', $messageReference)->exists()) {
            throw new InvalidArgumentException('Support message identity already exists.');
        }
        $latestSequence = DB::table('support_ticket_messages')->where('ticket_id', $ticket->value)->max('sequence');
        $sequence = ($latestSequence === null ? 0 : DatabaseRow::integerValue($latestSequence, 'sequence')) + 1;
        DB::table('support_ticket_messages')->insert([
            'id' => $message->value, 'ticket_id' => $ticket->value, 'ticket_revision' => $ticketRevision,
            'sequence' => $sequence, 'message_reference' => $messageReference,
            'projection' => $projection->value, 'visibility_context_reference' => $visibilityContextReference,
            'recipient_reference' => $recipientReference, 'author_reference' => $author->value, 'body' => $body,
            'author_participant_id' => $authorParticipant?->value,
            'author_participant_role' => $authorParticipantRole,
            'idempotency_key' => $idempotencyKey, 'actor_reference' => $actor->value,
            'reason' => $reason, 'recorded_at' => DB::raw('clock_timestamp()'),
        ]);

        return $message;
    }

    /** @return array<string,string|int|null> */
    public function snapshot(CanonicalIdentifier $message): array
    {
        $this->requireTransaction();
        $row = DB::table('support_ticket_messages')->where('id', $message->value)->lockForUpdate()->first();
        if ($row === null) {
            throw new InvalidArgumentException('Support message is unavailable.');
        }

        return [
            'record_family' => 'support', 'record_type' => 'support_conversation_message',
            'record_id' => DatabaseRow::string($row, 'id'), 'ticket_id' => DatabaseRow::string($row, 'ticket_id'),
            'ticket_revision' => DatabaseRow::integer($row, 'ticket_revision'), 'sequence' => DatabaseRow::integer($row, 'sequence'),
            'message_reference' => DatabaseRow::string($row, 'message_reference'),
            'projection' => DatabaseRow::string($row, 'projection'),
            'visibility_context_reference' => DatabaseRow::string($row, 'visibility_context_reference'),
            'author_reference' => DatabaseRow::string($row, 'author_reference'),
            'author_participant_id' => DatabaseRow::nullableString($row, 'author_participant_id'),
            'author_participant_role' => DatabaseRow::nullableString($row, 'author_participant_role'),
        ];
    }

    private function requireTransaction(): void
    {
        if (DB::transactionLevel() < 1) {
            throw new InvalidArgumentException('Support conversation work requires its owning transaction.');
        }
    }

    private function requireReference(string $value, int $max, string $message): void
    {
        if ($value === '' || trim($value) !== $value || mb_strlen($value) > $max
            || preg_match('/[\r\n\x00]/', $value)) {
            throw new InvalidArgumentException($message);
        }
    }

    private function requireIdempotencyKey(string $value): void
    {
        if (preg_match('/^[A-Za-z0-9][A-Za-z0-9_.:-]{0,199}$/D', $value) !== 1) {
            throw new InvalidArgumentException('Support message idempotency key is unavailable.');
        }
    }

    private function requireReason(string $reason): void
    {
        if ($reason === '' || trim($reason) !== $reason || mb_strlen($reason) > 500) {
            throw new InvalidArgumentException('Support message operation reason is invalid.');
        }
    }
}

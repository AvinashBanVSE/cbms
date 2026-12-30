<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Support\SupportConversationLedger;
use App\Application\Support\SupportConversationProjection;
use App\Application\Support\SupportParticipantLedger;
use App\Application\Support\SupportTicketLedger;
use App\Application\Support\SupportTicketState;
use App\Shared\Database\DatabaseRow;
use App\Shared\Identity\CanonicalIdentifier;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\TestCase;

final class SupportConversationLedgerTest extends TestCase
{
    use DatabaseTransactions;

    public function test_database_rejects_a_customer_reply_with_a_mismatched_participant_role(): void
    {
        $tickets = new SupportTicketLedger;
        $participants = new SupportParticipantLedger;
        $ticket = CanonicalIdentifier::generate();
        $participant = CanonicalIdentifier::generate();
        $actor = CanonicalIdentifier::generate();

        $this->expectException(QueryException::class);
        DB::transaction(function () use ($tickets, $participants, $ticket, $participant, $actor): void {
            $tickets->materializeSubmitted(
                $ticket, 'TKT-000047', 'question', 'Database binding ticket', 'Details.',
                'requester-47', 'account-47', 'organization-47', 'unit-47', 'provider-47', 'provider-47',
                'support-ticket-key-47', $actor, 'materialize database binding ticket',
            );
            $participants->add(
                $participant, $ticket, 'customer-47', 'customer', 'account-47',
                'support.conversation', 'normal', 'support-participant-key-47', $actor,
                'grant database binding participant',
            );
            DB::table('support_ticket_messages')->insert([
                'id' => CanonicalIdentifier::generate()->value, 'ticket_id' => $ticket->value,
                'ticket_revision' => 1, 'sequence' => 1, 'message_reference' => 'MSG-000010',
                'projection' => SupportConversationProjection::CustomerReply->value,
                'visibility_context_reference' => 'provider-47', 'recipient_reference' => null,
                'author_reference' => $participant->value, 'body' => 'Mismatched role.',
                'author_participant_id' => $participant->value, 'author_participant_role' => 'provider_agent',
                'idempotency_key' => 'support-message-key-49', 'actor_reference' => $actor->value,
                'reason' => 'reject mismatched persisted author role', 'recorded_at' => now(),
            ]);
        });
    }

    public function test_messages_are_append_only_ticket_bound_and_idempotent(): void
    {
        $tickets = new SupportTicketLedger;
        $messages = new SupportConversationLedger;
        $ticket = CanonicalIdentifier::generate();
        $first = CanonicalIdentifier::generate();
        $second = CanonicalIdentifier::generate();
        $third = CanonicalIdentifier::generate();
        $participant = CanonicalIdentifier::generate();
        $actor = CanonicalIdentifier::generate();

        DB::transaction(function () use (
            $tickets, $messages, $ticket, $first, $second, $third, $participant, $actor,
        ): void {
            $tickets->materializeSubmitted(
                $ticket, 'TKT-000040', 'question', 'Conversation ticket', 'Conversation details.',
                'requester-40', 'account-40', 'organization-40', 'unit-40', 'provider-40', 'provider-40',
                'support-ticket-key-40', $actor, 'materialize conversation ticket',
            );
            (new SupportParticipantLedger)->add(
                $participant, $ticket, 'customer-40', 'customer', 'account-40',
                'support.conversation', 'normal', 'support-participant-key-40', $actor,
                'grant customer conversation participant',
            );
            $messages->append(
                $first, $ticket, 1, 'MSG-000001', SupportConversationProjection::CustomerReply,
                'provider-40', null, $participant, 'Customer reply.', 'support-message-key-40', $actor,
                'append customer reply', $participant, 'customer',
            );
            $messages->append(
                $first, $ticket, 1, 'MSG-000001', SupportConversationProjection::CustomerReply,
                'provider-40', null, $participant, 'Customer reply.', 'support-message-key-40', $actor,
                'replay customer reply', $participant, 'customer',
            );
            $messages->append(
                $second, $ticket, 1, 'MSG-000002', SupportConversationProjection::ProviderInternalNote,
                'provider-40', null, $actor, 'Internal note.', 'support-message-key-41', $actor,
                'append internal note',
            );
            $messages->append(
                $third, $ticket, 1, 'MSG-000003', SupportConversationProjection::EscalationMessage,
                'provider-40', 'main-portal-desk-40', $actor, 'Escalation message.',
                'support-message-key-42', $actor, 'append escalation message',
            );

            $snapshot = $messages->snapshot($first);
            self::assertSame($first->value, $snapshot['record_id']);
            self::assertSame('MSG-000001', $snapshot['message_reference']);
            self::assertSame(SupportConversationProjection::CustomerReply->value, $snapshot['projection']);
            self::assertSame($participant->value, $snapshot['author_reference']);
            self::assertSame($participant->value, $snapshot['author_participant_id']);
            self::assertSame('customer', $snapshot['author_participant_role']);

            self::assertSame(3, DB::table('support_ticket_messages')->where('ticket_id', $ticket->value)->count());
            self::assertSame([1, 2, 3], DB::table('support_ticket_messages')->where('ticket_id', $ticket->value)
                ->orderBy('sequence')->pluck('sequence')
                ->map(static fn (mixed $value): int => DatabaseRow::integerValue($value, 'sequence'))->all());
        });
    }

    public function test_messages_cannot_be_appended_to_a_terminal_ticket(): void
    {
        $tickets = new SupportTicketLedger;
        $messages = new SupportConversationLedger;
        $ticket = CanonicalIdentifier::generate();
        $actor = CanonicalIdentifier::generate();

        $this->expectException(InvalidArgumentException::class);
        DB::transaction(function () use ($tickets, $messages, $ticket, $actor): void {
            $tickets->materializeSubmitted(
                $ticket, 'TKT-000041', 'question', 'Closed conversation ticket', 'Details.',
                'requester-41', 'account-41', 'organization-41', 'unit-41', 'provider-41', 'provider-41',
                'support-ticket-key-41', $actor, 'materialize closed conversation ticket',
            );
            $tickets->transition($ticket, 1, SupportTicketState::InProgress, $actor, 'start ticket');
            $tickets->transition($ticket, 2, SupportTicketState::Resolved, $actor, 'resolve ticket');
            $tickets->transition($ticket, 3, SupportTicketState::Closed, $actor, 'close ticket');
            $messages->append(
                CanonicalIdentifier::generate(), $ticket, 4, 'MSG-000004', SupportConversationProjection::SystemEvent,
                'provider-41', null, $actor, 'Forbidden terminal message.', 'support-message-key-43', $actor,
                'reject terminal message',
            );
        });
    }

    public function test_customer_reply_cannot_use_an_unbound_author_reference(): void
    {
        $tickets = new SupportTicketLedger;
        $messages = new SupportConversationLedger;
        $ticket = CanonicalIdentifier::generate();
        $actor = CanonicalIdentifier::generate();

        $this->expectException(InvalidArgumentException::class);
        DB::transaction(function () use ($tickets, $messages, $ticket, $actor): void {
            $tickets->materializeSubmitted(
                $ticket, 'TKT-000045', 'question', 'Unbound reply ticket', 'Details.',
                'requester-45', 'account-45', 'organization-45', 'unit-45', 'provider-45', 'provider-45',
                'support-ticket-key-45', $actor, 'materialize unbound reply ticket',
            );
            $messages->append(
                CanonicalIdentifier::generate(), $ticket, 1, 'MSG-000008', SupportConversationProjection::CustomerReply,
                'provider-45', null, $actor, 'Unbound reply.', 'support-message-key-47', $actor,
                'reject unbound customer reply',
            );
        });
    }

    public function test_private_note_cannot_carry_customer_reply_authorship_binding(): void
    {
        $tickets = new SupportTicketLedger;
        $messages = new SupportConversationLedger;
        $participants = new SupportParticipantLedger;
        $ticket = CanonicalIdentifier::generate();
        $participant = CanonicalIdentifier::generate();
        $actor = CanonicalIdentifier::generate();

        $this->expectException(InvalidArgumentException::class);
        DB::transaction(function () use ($tickets, $messages, $participants, $ticket, $participant, $actor): void {
            $tickets->materializeSubmitted(
                $ticket, 'TKT-000046', 'question', 'Private note binding ticket', 'Details.',
                'requester-46', 'account-46', 'organization-46', 'unit-46', 'provider-46', 'provider-46',
                'support-ticket-key-46', $actor, 'materialize private note binding ticket',
            );
            $participants->add(
                $participant, $ticket, 'customer-46', 'customer', 'account-46',
                'support.conversation', 'normal', 'support-participant-key-46', $actor,
                'grant private note binding participant',
            );
            $messages->append(
                CanonicalIdentifier::generate(), $ticket, 1, 'MSG-000009', SupportConversationProjection::ProviderInternalNote,
                'provider-46', null, $actor, 'Private note.', 'support-message-key-48', $actor,
                'reject private note author binding', $participant, 'customer',
            );
        });
    }

    public function test_escalation_messages_require_an_exact_recipient(): void
    {
        $tickets = new SupportTicketLedger;
        $messages = new SupportConversationLedger;
        $ticket = CanonicalIdentifier::generate();
        $actor = CanonicalIdentifier::generate();

        $this->expectException(InvalidArgumentException::class);
        DB::transaction(function () use ($tickets, $messages, $ticket, $actor): void {
            $tickets->materializeSubmitted(
                $ticket, 'TKT-000043', 'question', 'Escalation ticket', 'Details.',
                'requester-43', 'account-43', 'organization-43', 'unit-43', 'provider-43', 'provider-43',
                'support-ticket-key-43', $actor, 'materialize escalation ticket',
            );
            $messages->append(
                CanonicalIdentifier::generate(), $ticket, 1, 'MSG-000006', SupportConversationProjection::EscalationMessage,
                'provider-43', null, $actor, 'Missing recipient.', 'support-message-key-45', $actor,
                'reject missing escalation recipient',
            );
        });
    }
}

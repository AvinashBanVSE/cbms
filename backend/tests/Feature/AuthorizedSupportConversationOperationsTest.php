<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Authorization\AuthorityChangeGuard;
use App\Application\Support\AuthorizedSupportConversationOperations;
use App\Application\Support\SupportConversationLedger;
use App\Application\Support\SupportConversationProjection;
use App\Application\Support\SupportParticipantLedger;
use App\Application\Support\SupportTicketLedger;
use App\Shared\Identity\CanonicalIdentifier;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\TestCase;

final class AuthorizedSupportConversationOperationsTest extends TestCase
{
    use DatabaseTransactions;

    public function test_conversation_append_uses_exact_support_binding(): void
    {
        $guard = new class implements AuthorityChangeGuard
        {
            /** @var list<string> */
            public array $operations = [];

            public function verify(string $operation, ?CanonicalIdentifier $actor, array $before,
                array $after, string $reason): void
            {
                $this->operations[] = $operation;
                if (($after['record_family'] ?? null) !== 'support'
                    || ($after['record_type'] ?? null) !== 'support_conversation_message'
                    || ($after['ticket_id'] ?? null) === null) {
                    throw new InvalidArgumentException('Support conversation binding unavailable.');
                }
            }
        };
        $tickets = new SupportTicketLedger;
        $operations = new AuthorizedSupportConversationOperations(
            new SupportConversationLedger, $tickets, $guard, new SupportParticipantLedger,
        );
        $ticket = CanonicalIdentifier::generate();
        $message = CanonicalIdentifier::generate();
        $actor = CanonicalIdentifier::generate();

        DB::transaction(function () use ($tickets, $operations, $ticket, $message, $actor): void {
            $tickets->materializeSubmitted(
                $ticket, 'TKT-000042', 'question', 'Authorized conversation ticket', 'Details.',
                'requester-42', 'account-42', 'organization-42', 'unit-42', 'provider-42', 'provider-42',
                'support-ticket-key-42', $actor, 'materialize authorized conversation ticket',
            );
            $operations->append(
                $message, $ticket, 1, 'MSG-000005', SupportConversationProjection::ProviderInternalNote,
                'provider-42', null, $actor, 'Authorized internal note.', 'support-message-key-44', $actor,
                'authorized internal note',
            );
        });

        self::assertSame(['support_conversation.append'], $guard->operations);
    }

    public function test_reply_binds_authorship_to_the_current_provider_agent_participant(): void
    {
        $guard = new class implements AuthorityChangeGuard
        {
            /** @var list<string> */
            public array $operations = [];

            public function verify(string $operation, ?CanonicalIdentifier $actor, array $before,
                array $after, string $reason): void
            {
                $this->operations[] = $operation;
                if (($after['author_participant_role'] ?? null) !== 'provider_agent'
                    || ($after['author_participant_id'] ?? null) !== ($after['author_reference'] ?? null)
                    || ($after['participant_reference'] ?? null) !== 'agent-44'
                    || ($after['participant_purpose'] ?? null) !== 'support.conversation'
                    || ($after['participant_revision'] ?? null) !== 1) {
                    throw new InvalidArgumentException('Support reply author binding unavailable.');
                }
            }
        };
        $tickets = new SupportTicketLedger;
        $participants = new SupportParticipantLedger;
        $operations = new AuthorizedSupportConversationOperations(
            new SupportConversationLedger, $tickets, $guard, $participants,
        );
        $ticket = CanonicalIdentifier::generate();
        $participant = CanonicalIdentifier::generate();
        $message = CanonicalIdentifier::generate();
        $actor = CanonicalIdentifier::generate();

        DB::transaction(function () use ($tickets, $participants, $operations, $ticket, $participant, $message, $actor): void {
            $tickets->materializeSubmitted(
                $ticket, 'TKT-000044', 'question', 'Agent reply ticket', 'Details.',
                'requester-44', 'account-44', 'organization-44', 'unit-44', 'provider-44', 'provider-44',
                'support-ticket-key-44', $actor, 'materialize agent reply ticket',
            );
            $participants->add(
                $participant, $ticket, 'agent-44', 'provider_agent', 'provider-44',
                'support.conversation', 'normal', 'support-participant-key-44', $actor,
                'grant agent reply participant',
            );
            $operations->appendReply(
                $message, $ticket, 1, 'MSG-000007', 'provider-44', $participant, 'agent-44',
                'Agent reply.', 'support-message-key-46', $actor, 'append agent reply',
            );
        });

        self::assertSame($participant->value, DB::table('support_ticket_messages')->value('author_participant_id'));
        self::assertSame('provider_agent', DB::table('support_ticket_messages')->value('author_participant_role'));
        self::assertSame('customer_reply', DB::table('support_ticket_messages')->value('projection'));
    }
}

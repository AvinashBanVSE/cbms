<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Support\SupportParticipantLedger;
use App\Application\Support\SupportTicketLedger;
use App\Application\Support\SupportTicketState;
use App\Shared\Identity\CanonicalIdentifier;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\TestCase;

final class SupportParticipantLedgerTest extends TestCase
{
    use DatabaseTransactions;

    public function test_participant_grant_is_idempotent_and_revocation_fences_current_access(): void
    {
        $tickets = new SupportTicketLedger;
        $participants = new SupportParticipantLedger;
        $ticket = CanonicalIdentifier::generate();
        $participant = CanonicalIdentifier::generate();
        $actor = CanonicalIdentifier::generate();

        DB::transaction(function () use ($tickets, $participants, $ticket, $participant, $actor): void {
            $tickets->materializeSubmitted(
                $ticket, 'TKT-000100', 'question', 'Participant ticket', 'Details.',
                'requester-100', 'account-100', 'organization-100', 'unit-100', 'provider-100', 'provider-100',
                'support-ticket-key-100', $actor, 'materialize participant ticket',
            );
            $arguments = [
                $participant, $ticket, 'participant-100', 'provider_agent', 'provider-100',
                'support.conversation', 'sensitive', 'support-participant-key-100', $actor,
                'grant support participant',
            ];
            $participants->add(...$arguments);
            $participants->add(...$arguments);
            self::assertSame('sensitive', $participants->assertCurrent(
                $participant, $ticket, 'participant-100', 'support.conversation',
            )['classification']);
            $participants->revoke($participant, 1, $actor, 'revoke participant access');
            $this->expectException(InvalidArgumentException::class);
            $participants->assertCurrent($participant, $ticket, 'participant-100', 'support.conversation');
        });
    }

    public function test_participant_cannot_be_added_to_a_terminal_ticket(): void
    {
        $tickets = new SupportTicketLedger;
        $participants = new SupportParticipantLedger;
        $ticket = CanonicalIdentifier::generate();
        $actor = CanonicalIdentifier::generate();

        $this->expectException(InvalidArgumentException::class);
        DB::transaction(function () use ($tickets, $participants, $ticket, $actor): void {
            $tickets->materializeSubmitted(
                $ticket, 'TKT-000101', 'question', 'Terminal participant ticket', 'Details.',
                'requester-101', 'account-101', 'organization-101', 'unit-101', 'provider-101', 'provider-101',
                'support-ticket-key-101', $actor, 'materialize terminal participant ticket',
            );
            $tickets->transition($ticket, 1, SupportTicketState::Rejected, $actor, 'reject ticket');
            $participants->add(
                CanonicalIdentifier::generate(), $ticket, 'participant-101', 'customer', 'account-101',
                'support.ticket', 'normal', 'support-participant-key-101', $actor, 'reject terminal participant',
            );
        });
    }
}

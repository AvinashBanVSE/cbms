<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Support\SupportResponsibilityLedger;
use App\Application\Support\SupportTicketLedger;
use App\Application\Support\SupportTicketState;
use App\Shared\Identity\CanonicalIdentifier;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\TestCase;

final class SupportResponsibilityLedgerTest extends TestCase
{
    use DatabaseTransactions;

    public function test_responsibility_assignment_preserves_one_current_interval_and_history(): void
    {
        $tickets = new SupportTicketLedger();
        $responsibilities = new SupportResponsibilityLedger();
        $ticket = CanonicalIdentifier::generate();
        $first = CanonicalIdentifier::generate();
        $second = CanonicalIdentifier::generate();
        $actor = CanonicalIdentifier::generate();

        DB::transaction(function () use ($tickets, $responsibilities, $ticket, $first, $second, $actor): void {
            $tickets->materializeSubmitted(
                $ticket, 'TKT-000050', 'incident', 'Assignment ticket', 'Details.',
                'requester-50', 'account-50', 'organization-50', 'unit-50', 'provider-50', 'provider-50',
                'support-ticket-key-50', $actor, 'materialize responsibility ticket',
            );
            $responsibilities->assign(
                $first, $ticket, 1, 'ASN-000001', 'desk-50', 'queue-50', null,
                'support-assignment-key-50', $actor, 'assign first desk and queue',
            );
            $responsibilities->assign(
                $first, $ticket, 1, 'ASN-000001', 'desk-50', 'queue-50', null,
                'support-assignment-key-50', $actor, 'replay first assignment',
            );
            $responsibilities->assign(
                $second, $ticket, 1, 'ASN-000002', 'desk-50', 'queue-51', 'agent-50',
                'support-assignment-key-51', $actor, 'reassign queue and agent',
            );

            self::assertSame(2, DB::table('support_ticket_responsibilities')->where('ticket_id', $ticket->value)->count());
            self::assertSame(1, DB::table('support_ticket_responsibilities')->where('ticket_id', $ticket->value)
                ->whereNull('ended_at')->count());
            self::assertSame('queue-51', DB::table('support_ticket_responsibilities')->where('id', $second->value)->value('queue_reference'));
            self::assertSame(3, DB::table('support_ticket_responsibility_history')->count());
        });
    }

    public function test_responsibility_cannot_be_assigned_to_a_resolved_or_stale_ticket(): void
    {
        $tickets = new SupportTicketLedger();
        $responsibilities = new SupportResponsibilityLedger();
        $ticket = CanonicalIdentifier::generate();
        $actor = CanonicalIdentifier::generate();

        $this->expectException(InvalidArgumentException::class);
        DB::transaction(function () use ($tickets, $responsibilities, $ticket, $actor): void {
            $tickets->materializeSubmitted(
                $ticket, 'TKT-000051', 'question', 'Resolved assignment ticket', 'Details.',
                'requester-51', 'account-51', 'organization-51', 'unit-51', 'provider-51', 'provider-51',
                'support-ticket-key-51', $actor, 'materialize resolved responsibility ticket',
            );
            $tickets->transition($ticket, 1, SupportTicketState::InProgress, $actor, 'start ticket');
            $tickets->transition($ticket, 2, SupportTicketState::Resolved, $actor, 'resolve ticket');
            $responsibilities->assign(
                CanonicalIdentifier::generate(), $ticket, 2, 'ASN-000003', 'desk-51', 'queue-51', null,
                'support-assignment-key-52', $actor, 'reject stale assignment',
            );
        });
    }
}

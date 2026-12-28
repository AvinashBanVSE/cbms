<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Support\MajorIncidentLedger;
use App\Application\Support\SupportOperationalTicketLinkLedger;
use App\Application\Support\SupportProblemLedger;
use App\Application\Support\SupportTicketLedger;
use App\Shared\Identity\CanonicalIdentifier;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\TestCase;

final class SupportOperationalTicketLinkLedgerTest extends TestCase
{
    use DatabaseTransactions;

    public function test_ticket_links_bind_exact_ticket_revision_and_are_idempotent(): void
    {
        $tickets = new SupportTicketLedger();
        $incidents = new MajorIncidentLedger();
        $problems = new SupportProblemLedger();
        $links = new SupportOperationalTicketLinkLedger();
        $ticket = CanonicalIdentifier::generate();
        $incident = CanonicalIdentifier::generate();
        $problem = CanonicalIdentifier::generate();
        $incidentLink = CanonicalIdentifier::generate();
        $problemLink = CanonicalIdentifier::generate();
        $actor = CanonicalIdentifier::generate();

        DB::transaction(function () use ($tickets, $incidents, $problems, $links, $ticket, $incident,
            $problem, $incidentLink, $problemLink, $actor): void {
            $tickets->materializeSubmitted(
                $ticket, 'TKT-000030', 'incident', 'Service failure', 'Service failure details.',
                'requester-30', 'account-30', 'organization-30', 'unit-30', 'provider-30', 'provider-30',
                'support-ticket-key-30', $actor, 'materialize link ticket',
            );
            $incidents->materializeReported(
                $incident, 'INC-000010', 'service:payments', 'P1', 'Payment incident.',
                'Reported.', CanonicalIdentifier::generate(), 'major-incident-key-10', $actor,
                'materialize link incident',
            );
            $problems->materializeIdentified(
                $problem, 'PRB-000010', 'service:payments', 'Payment problem.',
                'Identified.', CanonicalIdentifier::generate(), 'support-problem-key-10', $actor,
                'materialize link problem',
            );
            $links->linkMajorIncident(
                $incidentLink, $ticket, 1, $incident, 'support-link-key-10', $actor,
                'link incident to ticket',
            );
            $links->linkMajorIncident(
                $incidentLink, $ticket, 1, $incident, 'support-link-key-10', $actor,
                'replay incident link',
            );
            $links->linkProblem(
                $problemLink, $ticket, 1, $problem, 'support-link-key-11', $actor,
                'link problem to ticket',
            );

            self::assertSame(2, DB::table('support_operational_ticket_links')
                ->where('ticket_id', $ticket->value)->count());
            self::assertSame('submitted', DB::table('support_tickets')->where('id', $ticket->value)->value('state'));
            self::assertSame(2, DB::table('support_operational_ticket_link_history')->count());
        });
    }

    public function test_ticket_link_rejects_stale_ticket_revision(): void
    {
        $tickets = new SupportTicketLedger();
        $incidents = new MajorIncidentLedger();
        $links = new SupportOperationalTicketLinkLedger();
        $ticket = CanonicalIdentifier::generate();
        $incident = CanonicalIdentifier::generate();
        $actor = CanonicalIdentifier::generate();

        $this->expectException(InvalidArgumentException::class);
        DB::transaction(function () use ($tickets, $incidents, $links, $ticket, $incident, $actor): void {
            $tickets->materializeSubmitted(
                $ticket, 'TKT-000031', 'incident', 'Stale link ticket', 'Details.',
                'requester-31', 'account-31', 'organization-31', 'unit-31', 'provider-31', 'provider-31',
                'support-ticket-key-31', $actor, 'materialize stale link ticket',
            );
            $incidents->materializeReported(
                $incident, 'INC-000011', 'service:identity', 'P2', 'Identity incident.',
                'Reported.', CanonicalIdentifier::generate(), 'major-incident-key-11', $actor,
                'materialize stale link incident',
            );
            $links->linkMajorIncident(
                CanonicalIdentifier::generate(), $ticket, 2, $incident, 'support-link-key-12', $actor,
                'reject stale ticket link',
            );
        });
    }
}

<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Support\InternalAssistanceRequestLedger;
use App\Application\Support\InternalAssistanceRequestState;
use App\Application\Support\SupportTicketLedger;
use App\Shared\Identity\CanonicalIdentifier;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class InternalAssistanceRequestLedgerTest extends TestCase
{
    use DatabaseTransactions;

    public function test_iar_is_bound_to_a_source_ticket_without_copying_ticket_content(): void
    {
        $tickets = new SupportTicketLedger();
        $ledger = new InternalAssistanceRequestLedger();
        $ticket = CanonicalIdentifier::generate();
        $request = CanonicalIdentifier::generate();
        $actor = CanonicalIdentifier::generate();

        DB::transaction(function () use ($tickets, $ledger, $ticket, $request, $actor): void {
            $tickets->materializeSubmitted(
                $ticket, 'TKT-000005', 'security_incident', 'Security concern', 'Restricted source content.',
                'requester-5', 'account-5', 'organization-5', 'unit-5', 'provider-5', 'provider-5',
                'support-ticket-key-5', $actor, 'materialize IAR source ticket',
            );
            $ledger->materializeSubmitted(
                $request, 'IAR-000001', $ticket, 'provider-desk-5', 'main-portal-desk',
                'security.review', 'iar-key-1', $actor, 'submit bounded IAR',
            );
            $ledger->materializeSubmitted(
                $request, 'IAR-000001', $ticket, 'provider-desk-5', 'main-portal-desk',
                'security.review', 'iar-key-1', $actor, 'replay bounded IAR',
            );

            $row = DB::table('support_internal_assistance_requests')->where('id', $request->value)->first();
            self::assertSame($ticket->value, $row->source_ticket_id);
            self::assertSame('security.review', $row->purpose);
            self::assertSame(1, DB::table('support_internal_assistance_request_history')
                ->where('request_id', $request->value)->count());
            self::assertArrayNotHasKey('description', get_object_vars($row));
        });
    }

    public function test_iar_lifecycle_requires_acceptance_before_completion(): void
    {
        $tickets = new SupportTicketLedger();
        $ledger = new InternalAssistanceRequestLedger();
        $ticket = CanonicalIdentifier::generate();
        $request = CanonicalIdentifier::generate();
        $actor = CanonicalIdentifier::generate();

        DB::transaction(function () use ($tickets, $ledger, $ticket, $request, $actor): void {
            $tickets->materializeSubmitted(
                $ticket, 'TKT-000006', 'incident', 'Incident', 'Incident details.',
                'requester-6', 'account-6', 'organization-6', 'unit-6', 'provider-6', 'provider-6',
                'support-ticket-key-6', $actor, 'materialize IAR lifecycle source',
            );
            $ledger->materializeSubmitted(
                $request, 'IAR-000002', $ticket, 'provider-desk-6', 'main-portal-desk',
                'continuity.review', 'iar-key-2', $actor, 'submit IAR lifecycle request',
            );
            self::assertSame(2, $ledger->transition(
                $request, 1, InternalAssistanceRequestState::Accepted, $actor, 'accept IAR',
            ));
            self::assertSame(3, $ledger->transition(
                $request, 2, InternalAssistanceRequestState::InProgress, $actor, 'start IAR',
            ));
            self::assertSame(4, $ledger->transition(
                $request, 3, InternalAssistanceRequestState::Resolved, $actor, 'resolve IAR',
            ));
            self::assertSame(5, $ledger->transition(
                $request, 4, InternalAssistanceRequestState::Completed, $actor, 'complete IAR',
            ));
            self::assertSame('completed', DB::table('support_internal_assistance_requests')
                ->where('id', $request->value)->value('state'));
        });
    }
}

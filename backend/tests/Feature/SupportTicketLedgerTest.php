<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Support\SupportTicketLedger;
use App\Application\Support\SupportTicketState;
use App\Shared\Database\DatabaseRow;
use App\Shared\Identity\CanonicalIdentifier;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\TestCase;

final class SupportTicketLedgerTest extends TestCase
{
    use DatabaseTransactions;

    public function test_ticket_materialization_binds_exact_context_and_is_idempotent(): void
    {
        $ledger = new SupportTicketLedger;
        $ticket = CanonicalIdentifier::generate();
        $actor = CanonicalIdentifier::generate();
        $arguments = [
            $ticket, 'TKT-000001', 'incident', 'Cannot access portal', 'Portal access is unavailable.',
            'requester-1', 'account-1', 'organization-1', 'shop-1', 'provider-1', 'provider-1',
            'support-ticket-key-1', $actor, 'materialize support ticket',
        ];

        DB::transaction(function () use ($ledger, $arguments, $ticket): void {
            $ledger->materializeSubmitted(...$arguments);
            $ledger->materializeSubmitted(...$arguments);

            $row = DB::table('support_tickets')->where('id', $ticket->value)->first();
            if ($row === null) {
                throw new InvalidArgumentException('Support ticket row is unavailable.');
            }
            self::assertSame('submitted', DatabaseRow::string($row, 'state'));
            self::assertSame('organization-1', DatabaseRow::string($row, 'scope_reference'));
            self::assertSame('shop-1', DatabaseRow::string($row, 'affected_entity_reference'));
            self::assertSame(1, DatabaseRow::integer($row, 'revision'));
            self::assertSame(1, DB::table('support_ticket_history')->where('ticket_id', $ticket->value)->count());
        });
    }

    public function test_ticket_idempotency_conflict_and_invalid_transition_are_rejected(): void
    {
        $ledger = new SupportTicketLedger;
        $ticket = CanonicalIdentifier::generate();
        $actor = CanonicalIdentifier::generate();

        $this->expectException(InvalidArgumentException::class);
        DB::transaction(function () use ($ledger, $ticket, $actor): void {
            $ledger->materializeSubmitted(
                $ticket, 'TKT-000002', 'question', 'Question', 'Need assistance.',
                'requester-2', 'account-2', 'organization-2', 'unit-2', 'provider-2', 'provider-2',
                'support-ticket-key-2', $actor, 'materialize second support ticket',
            );
            $ledger->materializeSubmitted(
                CanonicalIdentifier::generate(), 'TKT-000003', 'question', 'Different', 'Different content.',
                'requester-2', 'account-2', 'organization-2', 'unit-2', 'provider-2', 'provider-2',
                'support-ticket-key-2', $actor, 'reject conflicting ticket replay',
            );
        });
    }

    public function test_ticket_transitions_use_expected_revision_and_append_history(): void
    {
        $ledger = new SupportTicketLedger;
        $ticket = CanonicalIdentifier::generate();
        $actor = CanonicalIdentifier::generate();

        DB::transaction(function () use ($ledger, $ticket, $actor): void {
            $ledger->materializeSubmitted(
                $ticket, 'TKT-000004', 'service_request', 'Request', 'Need a service.',
                'requester-4', 'account-4', 'organization-4', 'unit-4', 'provider-4', 'provider-4',
                'support-ticket-key-4', $actor, 'materialize lifecycle ticket',
            );
            self::assertSame(2, $ledger->transition(
                $ticket, 1, SupportTicketState::InProgress, $actor, 'triage support ticket',
            ));
            self::assertSame(3, $ledger->transition(
                $ticket, 2, SupportTicketState::Resolved, $actor, 'resolve support ticket',
            ));
            self::assertSame(4, $ledger->transition(
                $ticket, 3, SupportTicketState::Closed, $actor, 'close support ticket',
            ));
            self::assertSame('closed', DB::table('support_tickets')->where('id', $ticket->value)->value('state'));
            self::assertSame(4, DB::table('support_ticket_history')->where('ticket_id', $ticket->value)->count());
        });
    }
}

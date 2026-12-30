<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Support\SupportFeedbackLedger;
use App\Application\Support\SupportTicketLedger;
use App\Application\Support\SupportTicketState;
use App\Shared\Database\DatabaseRow;
use App\Shared\Identity\CanonicalIdentifier;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\TestCase;

final class SupportFeedbackLedgerTest extends TestCase
{
    use DatabaseTransactions;

    public function test_one_feedback_is_idempotent_and_does_not_change_closed_ticket(): void
    {
        $tickets = new SupportTicketLedger;
        $feedbacks = new SupportFeedbackLedger;
        $ticket = CanonicalIdentifier::generate();
        $feedback = CanonicalIdentifier::generate();
        $actor = CanonicalIdentifier::generate();

        DB::transaction(function () use ($tickets, $feedbacks, $ticket, $feedback, $actor): void {
            $tickets->materializeSubmitted(
                $ticket, 'TKT-000020', 'service_request', 'Resolved request', 'Resolved details.',
                'requester-20', 'account-20', 'organization-20', 'unit-20', 'provider-20', 'provider-20',
                'support-ticket-key-20', $actor, 'materialize feedback ticket',
            );
            $tickets->transition($ticket, 1, SupportTicketState::InProgress, $actor, 'start ticket');
            $tickets->transition($ticket, 2, SupportTicketState::Resolved, $actor, 'resolve ticket');
            $tickets->transition($ticket, 3, SupportTicketState::Closed, $actor, 'close ticket');

            $first = $feedbacks->submit(
                $feedback, $ticket, 4, $actor, 5, 'Resolved clearly.',
                'support-feedback-key-20', $actor, 'submit customer feedback',
            );
            $second = $feedbacks->submit(
                $feedback, $ticket, 4, $actor, 5, 'Resolved clearly.',
                'support-feedback-key-20', $actor, 'replay customer feedback',
            );

            self::assertSame($feedback->value, $first->value);
            self::assertSame($feedback->value, $second->value);
            self::assertSame(1, DB::table('support_ticket_feedback')->where('ticket_id', $ticket->value)->count());
            self::assertSame('closed', DB::table('support_tickets')->where('id', $ticket->value)->value('state'));
            self::assertSame(4, DatabaseRow::integerValue(
                DB::table('support_tickets')->where('id', $ticket->value)->value('revision'), 'ticket revision',
            ));
        });
    }

    public function test_feedback_rejects_invalid_rating_before_persistence(): void
    {
        $tickets = new SupportTicketLedger;
        $feedbacks = new SupportFeedbackLedger;
        $ticket = CanonicalIdentifier::generate();
        $actor = CanonicalIdentifier::generate();

        $this->expectException(InvalidArgumentException::class);
        DB::transaction(function () use ($tickets, $feedbacks, $ticket, $actor): void {
            $tickets->materializeSubmitted(
                $ticket, 'TKT-000021', 'question', 'Open request', 'Open details.',
                'requester-21', 'account-21', 'organization-21', 'unit-21', 'provider-21', 'provider-21',
                'support-ticket-key-21', $actor, 'materialize open feedback ticket',
            );
            $feedbacks->submit(
                CanonicalIdentifier::generate(), $ticket, 1, $actor, 6, null,
                'support-feedback-key-21', $actor, 'reject invalid feedback',
            );
        });
    }

    public function test_feedback_requires_an_exact_closed_ticket_revision(): void
    {
        $tickets = new SupportTicketLedger;
        $feedbacks = new SupportFeedbackLedger;
        $ticket = CanonicalIdentifier::generate();
        $actor = CanonicalIdentifier::generate();

        $this->expectException(InvalidArgumentException::class);
        DB::transaction(function () use ($tickets, $feedbacks, $ticket, $actor): void {
            $tickets->materializeSubmitted(
                $ticket, 'TKT-000023', 'question', 'Open request', 'Open details.',
                'requester-23', 'account-23', 'organization-23', 'unit-23', 'provider-23', 'provider-23',
                'support-ticket-key-23', $actor, 'materialize open feedback ticket',
            );
            $feedbacks->submit(
                CanonicalIdentifier::generate(), $ticket, 1, $actor, 5, null,
                'support-feedback-key-23', $actor, 'reject open ticket feedback',
            );
        });
    }
}

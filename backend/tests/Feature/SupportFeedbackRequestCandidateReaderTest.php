<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Support\SupportFeedbackLedger;
use App\Application\Support\SupportFeedbackRequestCandidateReader;
use App\Application\Support\SupportTicketLedger;
use App\Application\Support\SupportTicketState;
use App\Shared\Identity\CanonicalIdentifier;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class SupportFeedbackRequestCandidateReaderTest extends TestCase
{
    use DatabaseTransactions;

    public function test_reader_binds_feedback_request_to_the_exact_closed_revision_and_stops_after_feedback(): void
    {
        $tickets = new SupportTicketLedger();
        $feedbacks = new SupportFeedbackLedger();
        $reader = new SupportFeedbackRequestCandidateReader();
        $ticket = CanonicalIdentifier::generate();
        $actor = CanonicalIdentifier::generate();

        DB::transaction(function () use ($tickets, $feedbacks, $reader, $ticket, $actor): void {
            $tickets->materializeSubmitted(
                $ticket, 'SUP-FEEDBACK-REQUEST-001', 'service_request', 'Closed request', 'Closed details.',
                'requester-feedback', 'account-feedback', 'organization-feedback', 'unit-feedback',
                'provider-feedback', 'provider-feedback', 'feedback-request-ticket', $actor,
                'materialize feedback request ticket',
            );
            $tickets->transition($ticket, 1, SupportTicketState::InProgress, $actor, 'start feedback request ticket');
            $tickets->transition($ticket, 2, SupportTicketState::Resolved, $actor, 'resolve feedback request ticket');
            $tickets->transition($ticket, 3, SupportTicketState::Closed, $actor, 'close feedback request ticket');

            $candidate = $reader->eligible($ticket);
            self::assertNotNull($candidate);
            self::assertSame(4, $candidate['closed_revision']);
            self::assertSame('support_feedback_request_'.$ticket->value.'_4', $candidate['idempotency_key']);

            $feedbacks->submit(
                CanonicalIdentifier::generate(), $ticket, 4, $actor, 5, null,
                'feedback-request-response', $actor, 'submit feedback request response',
            );
            self::assertNull($reader->eligible($ticket));
        });
    }

    public function test_open_and_stale_closed_records_are_not_feedback_request_candidates(): void
    {
        $tickets = new SupportTicketLedger();
        $reader = new SupportFeedbackRequestCandidateReader();
        $ticket = CanonicalIdentifier::generate();
        $actor = CanonicalIdentifier::generate();

        DB::transaction(function () use ($tickets, $reader, $ticket, $actor): void {
            $tickets->materializeSubmitted(
                $ticket, 'SUP-FEEDBACK-REQUEST-002', 'question', 'Open question', 'Open details.',
                'requester-feedback-2', 'account-feedback-2', 'organization-feedback-2', 'unit-feedback-2',
                'provider-feedback-2', 'provider-feedback-2', 'feedback-request-ticket-2', $actor,
                'materialize open feedback request ticket',
            );
            self::assertNull($reader->eligible($ticket));
            $tickets->transition($ticket, 1, SupportTicketState::InProgress, $actor, 'start stale feedback ticket');
            $tickets->transition($ticket, 2, SupportTicketState::Resolved, $actor, 'resolve stale feedback ticket');
            self::assertNull($reader->eligible($ticket));
        });
    }
}

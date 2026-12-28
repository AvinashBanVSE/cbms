<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Communication\NotificationTimingLedger;
use App\Application\Support\SupportFeedbackRequestCandidateReader;
use App\Application\Support\SupportFeedbackRequestMaterializer;
use App\Application\Support\SupportTicketLedger;
use App\Application\Support\SupportTicketState;
use App\Shared\Identity\CanonicalIdentifier;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class SupportFeedbackRequestMaterializerTest extends TestCase
{
    use DatabaseTransactions;

    public function test_materializes_one_exact_closed_feedback_request_idempotently_without_dispatch(): void
    {
        $tickets = new SupportTicketLedger();
        $ticket = CanonicalIdentifier::generate();
        $actor = CanonicalIdentifier::generate();
        $policy = CanonicalIdentifier::generate();

        DB::transaction(function () use ($tickets, $ticket, $actor, $policy): void {
            $tickets->materializeSubmitted(
                $ticket, 'SUP-FEEDBACK-MAT-001', 'service_request', 'Closed request', 'Closed details.',
                'requester-feedback-materializer', 'account-feedback-materializer',
                'organization-feedback-materializer', 'unit-feedback-materializer',
                'provider-feedback-materializer', 'provider-feedback-materializer',
                'feedback-materializer-ticket', $actor, 'materialize feedback materializer ticket',
            );
            $tickets->transition($ticket, 1, SupportTicketState::InProgress, $actor, 'start feedback materializer ticket');
            $tickets->transition($ticket, 2, SupportTicketState::Resolved, $actor, 'resolve feedback materializer ticket');
            $tickets->transition($ticket, 3, SupportTicketState::Closed, $actor, 'close feedback materializer ticket');

            $materializer = new SupportFeedbackRequestMaterializer(
                new SupportFeedbackRequestCandidateReader(), new NotificationTimingLedger(),
            );
            $first = $materializer->materialize($ticket, $policy, $actor, 'materialize feedback request');
            $second = $materializer->materialize($ticket, $policy, $actor, 'replay feedback request');

            self::assertNotNull($first);
            self::assertSame($ticket->value, $first['ticket']);
            self::assertSame(4, $first['closed_revision']);
            self::assertFalse($first['materialized']);
            self::assertNotNull($second);
            self::assertSame($first['occurrence'], $second['occurrence']);
            self::assertTrue($second['materialized']);
            self::assertSame(1, DB::table('communication_notification_schedule_occurrences')
                ->where('idempotency_key', 'support_feedback_request_'.$ticket->value.'_4')->count());
            self::assertSame(0, DB::table('communication_notification_intents')
                ->where('idempotency_key', 'support_feedback_request_'.$ticket->value.'_4')->count());
        });
    }

    public function test_materializer_does_not_create_feedback_request_for_an_open_ticket(): void
    {
        $tickets = new SupportTicketLedger();
        $ticket = CanonicalIdentifier::generate();
        $actor = CanonicalIdentifier::generate();
        $policy = CanonicalIdentifier::generate();

        DB::transaction(function () use ($tickets, $ticket, $actor, $policy): void {
            $tickets->materializeSubmitted(
                $ticket, 'SUP-FEEDBACK-MAT-002', 'question', 'Open question', 'Open details.',
                'requester-feedback-materializer-2', 'account-feedback-materializer-2',
                'organization-feedback-materializer-2', 'unit-feedback-materializer-2',
                'provider-feedback-materializer-2', 'provider-feedback-materializer-2',
                'feedback-materializer-ticket-2', $actor, 'materialize open feedback materializer ticket',
            );

            $materializer = new SupportFeedbackRequestMaterializer(
                new SupportFeedbackRequestCandidateReader(), new NotificationTimingLedger(),
            );

            self::assertNull($materializer->materialize(
                $ticket, $policy, $actor, 'do not materialize open feedback request',
            ));
            self::assertSame(0, DB::table('communication_notification_schedule_occurrences')
                ->where('idempotency_key', 'like', 'support_feedback_request_'.$ticket->value.'%')->count());
        });
    }
}

<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Authorization\AuthorityChangeGuard;
use App\Application\Support\AuthorizedSupportFeedbackOperations;
use App\Application\Support\SupportFeedbackLedger;
use App\Application\Support\SupportTicketLedger;
use App\Application\Support\SupportTicketState;
use App\Shared\Identity\CanonicalIdentifier;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\TestCase;

final class AuthorizedSupportFeedbackOperationsTest extends TestCase
{
    use DatabaseTransactions;

    public function test_feedback_submission_uses_exact_support_feedback_binding(): void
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
                    || ($after['record_type'] ?? null) !== 'support_feedback'
                    || ($after['ticket_state'] ?? null) !== 'closed') {
                    throw new InvalidArgumentException('Support feedback binding unavailable.');
                }
            }
        };
        $tickets = new SupportTicketLedger();
        $operations = new AuthorizedSupportFeedbackOperations(new SupportFeedbackLedger(), $tickets, $guard);
        $ticket = CanonicalIdentifier::generate();
        $feedback = CanonicalIdentifier::generate();
        $actor = CanonicalIdentifier::generate();

        DB::transaction(function () use ($tickets, $operations, $ticket, $feedback, $actor): void {
            $tickets->materializeSubmitted(
                $ticket, 'TKT-000022', 'question', 'Closed request', 'Closed details.',
                'requester-22', 'account-22', 'organization-22', 'unit-22', 'provider-22', 'provider-22',
                'support-ticket-key-22', $actor, 'materialize authorized feedback ticket',
            );
            $tickets->transition($ticket, 1, SupportTicketState::InProgress, $actor, 'start ticket');
            $tickets->transition($ticket, 2, SupportTicketState::Resolved, $actor, 'resolve ticket');
            $tickets->transition($ticket, 3, SupportTicketState::Closed, $actor, 'close ticket');
            $operations->submit(
                $feedback, $ticket, 4, $actor, 4, 'Good resolution.',
                'support-feedback-key-22', $actor, 'authorized feedback submission',
            );
        });

        self::assertSame(['support_feedback.submit'], $guard->operations);
    }
}

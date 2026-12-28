<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Support\SupportTicketLifecycle;
use App\Application\Support\SupportTicketState;
use InvalidArgumentException;
use Tests\TestCase;

final class SupportTicketLifecycleTest extends TestCase
{
    public function test_authorized_support_ticket_lifecycle_paths_are_explicit(): void
    {
        $lifecycle = new SupportTicketLifecycle();

        self::assertSame(SupportTicketState::InProgress,
            $lifecycle->transition(SupportTicketState::Submitted, SupportTicketState::InProgress));
        self::assertSame(SupportTicketState::AwaitingCustomer,
            $lifecycle->transition(SupportTicketState::InProgress, SupportTicketState::AwaitingCustomer));
        self::assertSame(SupportTicketState::InProgress,
            $lifecycle->transition(SupportTicketState::AwaitingCustomer, SupportTicketState::InProgress));
        self::assertSame(SupportTicketState::Resolved,
            $lifecycle->transition(SupportTicketState::InProgress, SupportTicketState::Resolved));
        self::assertSame(SupportTicketState::Closed,
            $lifecycle->transition(SupportTicketState::Resolved, SupportTicketState::Closed));
        self::assertSame(SupportTicketState::Cancelled,
            $lifecycle->transition(SupportTicketState::Submitted, SupportTicketState::Cancelled));
        self::assertSame(SupportTicketState::Rejected,
            $lifecycle->transition(SupportTicketState::Submitted, SupportTicketState::Rejected));
    }

    public function test_invalid_support_ticket_transitions_and_terminal_revival_are_rejected(): void
    {
        $lifecycle = new SupportTicketLifecycle();

        foreach ([
            [SupportTicketState::Submitted, SupportTicketState::Resolved],
            [SupportTicketState::AwaitingCustomer, SupportTicketState::Resolved],
            [SupportTicketState::AwaitingExternal, SupportTicketState::Closed],
            [SupportTicketState::Closed, SupportTicketState::InProgress],
            [SupportTicketState::Cancelled, SupportTicketState::InProgress],
            [SupportTicketState::Rejected, SupportTicketState::InProgress],
        ] as [$current, $next]) {
            try {
                $lifecycle->transition($current, $next);
                self::fail('Invalid support ticket transition was accepted.');
            } catch (InvalidArgumentException $exception) {
                self::assertSame('Support ticket transition is unavailable.', $exception->getMessage());
            }
        }
    }

    public function test_resolution_can_reopen_only_for_a_new_eligible_cycle(): void
    {
        $lifecycle = new SupportTicketLifecycle();

        self::assertSame(SupportTicketState::InProgress,
            $lifecycle->transition(SupportTicketState::Resolved, SupportTicketState::InProgress));
        self::assertFalse(SupportTicketState::Resolved->isTerminal());
        self::assertTrue(SupportTicketState::Closed->isTerminal());
    }
}

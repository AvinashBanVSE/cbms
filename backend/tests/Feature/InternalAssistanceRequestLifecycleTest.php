<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Support\InternalAssistanceRequestLifecycle;
use App\Application\Support\InternalAssistanceRequestState;
use InvalidArgumentException;
use Tests\TestCase;

final class InternalAssistanceRequestLifecycleTest extends TestCase
{
    public function test_iar_acceptance_and_resolution_path_is_explicit(): void
    {
        $lifecycle = new InternalAssistanceRequestLifecycle();

        self::assertSame(InternalAssistanceRequestState::Accepted,
            $lifecycle->transition(InternalAssistanceRequestState::Submitted,
                InternalAssistanceRequestState::Accepted));
        self::assertSame(InternalAssistanceRequestState::InProgress,
            $lifecycle->transition(InternalAssistanceRequestState::Accepted,
                InternalAssistanceRequestState::InProgress));
        self::assertSame(InternalAssistanceRequestState::AwaitingInformation,
            $lifecycle->transition(InternalAssistanceRequestState::InProgress,
                InternalAssistanceRequestState::AwaitingInformation));
        self::assertSame(InternalAssistanceRequestState::InProgress,
            $lifecycle->transition(InternalAssistanceRequestState::AwaitingInformation,
                InternalAssistanceRequestState::InProgress));
        self::assertSame(InternalAssistanceRequestState::Resolved,
            $lifecycle->transition(InternalAssistanceRequestState::InProgress,
                InternalAssistanceRequestState::Resolved));
        self::assertSame(InternalAssistanceRequestState::Completed,
            $lifecycle->transition(InternalAssistanceRequestState::Resolved,
                InternalAssistanceRequestState::Completed));
    }

    public function test_iar_rejection_cancellation_and_terminal_revival_are_rejected(): void
    {
        $lifecycle = new InternalAssistanceRequestLifecycle();

        foreach ([
            [InternalAssistanceRequestState::Submitted, InternalAssistanceRequestState::InProgress],
            [InternalAssistanceRequestState::Accepted, InternalAssistanceRequestState::Resolved],
            [InternalAssistanceRequestState::Rejected, InternalAssistanceRequestState::Accepted],
            [InternalAssistanceRequestState::Cancelled, InternalAssistanceRequestState::InProgress],
            [InternalAssistanceRequestState::Completed, InternalAssistanceRequestState::InProgress],
        ] as [$current, $next]) {
            try {
                $lifecycle->transition($current, $next);
                self::fail('Invalid Internal Assistance Request transition was accepted.');
            } catch (InvalidArgumentException $exception) {
                self::assertSame('Internal Assistance Request transition is unavailable.', $exception->getMessage());
            }
        }

        self::assertTrue(InternalAssistanceRequestState::Completed->isTerminal());
        self::assertTrue(InternalAssistanceRequestState::Rejected->isTerminal());
        self::assertTrue(InternalAssistanceRequestState::Cancelled->isTerminal());
    }
}

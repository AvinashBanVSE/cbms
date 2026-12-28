<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Support\SupportEscalationLifecycle;
use App\Application\Support\SupportEscalationState;
use InvalidArgumentException;
use Tests\TestCase;

final class SupportEscalationLifecycleTest extends TestCase
{
    public function test_escalation_acceptance_and_completion_are_explicit(): void
    {
        $lifecycle = new SupportEscalationLifecycle();

        self::assertSame(SupportEscalationState::Accepted,
            $lifecycle->transition(SupportEscalationState::Pending, SupportEscalationState::Accepted));
        self::assertSame(SupportEscalationState::Completed,
            $lifecycle->transition(SupportEscalationState::Accepted, SupportEscalationState::Completed));
        self::assertSame(SupportEscalationState::Rejected,
            $lifecycle->transition(SupportEscalationState::Pending, SupportEscalationState::Rejected));
        self::assertSame(SupportEscalationState::Withdrawn,
            $lifecycle->transition(SupportEscalationState::Pending, SupportEscalationState::Withdrawn));
    }

    public function test_escalation_terminal_states_cannot_be_revived(): void
    {
        $lifecycle = new SupportEscalationLifecycle();

        foreach ([
            [SupportEscalationState::Pending, SupportEscalationState::Completed],
            [SupportEscalationState::Accepted, SupportEscalationState::Rejected],
            [SupportEscalationState::Completed, SupportEscalationState::Accepted],
            [SupportEscalationState::Rejected, SupportEscalationState::Accepted],
            [SupportEscalationState::Withdrawn, SupportEscalationState::Accepted],
        ] as [$current, $next]) {
            try {
                $lifecycle->transition($current, $next);
                self::fail('Invalid support escalation transition was accepted.');
            } catch (InvalidArgumentException $exception) {
                self::assertSame('Support escalation transition is unavailable.', $exception->getMessage());
            }
        }
    }
}

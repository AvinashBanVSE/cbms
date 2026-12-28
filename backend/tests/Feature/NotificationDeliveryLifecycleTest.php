<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Communication\NotificationDeliveryAttemptOutcome;
use App\Application\Communication\NotificationDeliveryAttemptState;
use App\Application\Communication\NotificationDeliveryState;
use PHPUnit\Framework\TestCase;

final class NotificationDeliveryLifecycleTest extends TestCase
{
    public function test_delivery_lifecycle_exposes_exact_approved_transition_matrix(): void
    {
        $expected = [
            NotificationDeliveryState::Pending->value => [
                NotificationDeliveryState::Processing->value, NotificationDeliveryState::Suppressed->value,
                NotificationDeliveryState::Cancelled->value, NotificationDeliveryState::Expired->value,
            ],
            NotificationDeliveryState::Processing->value => [
                NotificationDeliveryState::Pending->value, NotificationDeliveryState::AwaitingEvidence->value,
                NotificationDeliveryState::Completed->value, NotificationDeliveryState::Suppressed->value,
                NotificationDeliveryState::Cancelled->value, NotificationDeliveryState::Expired->value,
                NotificationDeliveryState::Failed->value,
            ],
            NotificationDeliveryState::AwaitingEvidence->value => [
                NotificationDeliveryState::Pending->value, NotificationDeliveryState::Completed->value,
                NotificationDeliveryState::Suppressed->value, NotificationDeliveryState::Cancelled->value,
                NotificationDeliveryState::Expired->value, NotificationDeliveryState::Failed->value,
            ],
            NotificationDeliveryState::Completed->value => [],
            NotificationDeliveryState::Suppressed->value => [],
            NotificationDeliveryState::Cancelled->value => [],
            NotificationDeliveryState::Expired->value => [],
            NotificationDeliveryState::Failed->value => [],
        ];
        foreach ($expected as $from => $destinations) {
            $state = NotificationDeliveryState::from($from);
            foreach (NotificationDeliveryState::cases() as $next) {
                self::assertSame(in_array($next->value, $destinations, true), $state->allowsTransitionTo($next),
                    $from.' -> '.$next->value);
            }
        }
        self::assertSame(17, array_sum(array_map('count', $expected)));
    }

    public function test_delivery_attempt_lifecycle_preserves_pre_dispatch_cancellation_and_terminality(): void
    {
        self::assertTrue(NotificationDeliveryAttemptState::Prepared->allowsTransitionTo(NotificationDeliveryAttemptState::Dispatching));
        self::assertTrue(NotificationDeliveryAttemptState::Prepared->allowsTransitionTo(NotificationDeliveryAttemptState::Cancelled));
        self::assertTrue(NotificationDeliveryAttemptState::Dispatching->allowsTransitionTo(NotificationDeliveryAttemptState::AwaitingEvidence));
        self::assertTrue(NotificationDeliveryAttemptState::Dispatching->allowsTransitionTo(NotificationDeliveryAttemptState::Closed));
        self::assertTrue(NotificationDeliveryAttemptState::AwaitingEvidence->allowsTransitionTo(NotificationDeliveryAttemptState::Closed));
        self::assertFalse(NotificationDeliveryAttemptState::AwaitingEvidence->allowsTransitionTo(NotificationDeliveryAttemptState::Dispatching));
        self::assertFalse(NotificationDeliveryAttemptState::Closed->allowsTransitionTo(NotificationDeliveryAttemptState::Prepared));
        self::assertFalse(NotificationDeliveryAttemptState::Cancelled->allowsTransitionTo(NotificationDeliveryAttemptState::Dispatching));
        self::assertCount(2, array_filter(NotificationDeliveryAttemptState::cases(), static fn (NotificationDeliveryAttemptState $state): bool => $state->isTerminal()));
    }

    public function test_attempt_outcomes_keep_acceptance_delivery_and_internal_persistence_distinct(): void
    {
        self::assertSame([
            'not_dispatched', 'confirmed_rejected', 'confirmed_non_delivery', 'confirmed_delivered',
            'accepted_without_confirmation', 'internally_persisted',
        ], array_map(static fn (NotificationDeliveryAttemptOutcome $outcome): string => $outcome->value,
            NotificationDeliveryAttemptOutcome::cases()));
    }
}

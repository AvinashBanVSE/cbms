<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Communication\NotificationDeliveryAttemptOutcome;
use App\Application\Communication\NotificationDeliveryAttemptState;
use App\Application\Communication\NotificationDeliveryState;
use App\Application\Communication\NotificationDigestCollectionState;
use App\Application\Communication\NotificationIntentState;
use App\Application\Communication\NotificationScheduleOccurrenceState;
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

    public function test_schedule_occurrence_and_intent_keep_their_own_ten_transition_matrices(): void
    {
        self::assertSame(10, $this->countTransitions(NotificationScheduleOccurrenceState::cases()));
        self::assertSame(10, $this->countTransitions(NotificationIntentState::cases()));
        self::assertTrue(NotificationScheduleOccurrenceState::Processing->allowsTransitionTo(NotificationScheduleOccurrenceState::Completed));
        self::assertTrue(NotificationIntentState::Processing->allowsTransitionTo(NotificationIntentState::Suppressed));
        self::assertFalse(NotificationScheduleOccurrenceState::Completed->allowsTransitionTo(NotificationScheduleOccurrenceState::Pending));
        self::assertFalse(NotificationIntentState::Suppressed->allowsTransitionTo(NotificationIntentState::Processing));
    }

    public function test_digest_collection_closes_or_cancels_without_reopening(): void
    {
        self::assertTrue(NotificationDigestCollectionState::Open->allowsTransitionTo(NotificationDigestCollectionState::Closed));
        self::assertTrue(NotificationDigestCollectionState::Open->allowsTransitionTo(NotificationDigestCollectionState::Cancelled));
        self::assertFalse(NotificationDigestCollectionState::Closed->allowsTransitionTo(NotificationDigestCollectionState::Open));
        self::assertFalse(NotificationDigestCollectionState::Cancelled->allowsTransitionTo(NotificationDigestCollectionState::Closed));
        self::assertTrue(NotificationDigestCollectionState::Closed->isTerminal());
        self::assertTrue(NotificationDigestCollectionState::Cancelled->isTerminal());
    }

    /** @param list<NotificationScheduleOccurrenceState|NotificationIntentState> $states */
    private function countTransitions(array $states): int
    {
        $count = 0;
        foreach ($states as $state) {
            foreach ($states as $next) {
                if ($state->allowsTransitionTo($next)) {
                    $count++;
                }
            }
        }

        return $count;
    }
}

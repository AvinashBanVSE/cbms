<?php

declare(strict_types=1);

namespace App\Application\Communication;

use App\Shared\Identity\CanonicalIdentifier;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/** Coordinates scheduler/planner/delivery claims without dispatching or changing business records. */
final class NotificationWorkerClaimCoordinator
{
    public function __construct(
        private readonly NotificationTimingLedger $timing,
        private readonly NotificationDeliveryLedger $deliveries,
    ) {}

    /** @return array{occurrence_revision:int,intent_revision:int} */
    public function claimOccurrenceAndIntent(
        CanonicalIdentifier $occurrence,
        CanonicalIdentifier $intent,
        CanonicalIdentifier $worker,
        CarbonImmutable $occurrenceLeaseUntil,
        CarbonImmutable $intentLeaseUntil,
        string $reason,
    ): array {
        $this->requireTransaction();
        $this->requireReason($reason);
        $intentRow = DB::table('communication_notification_intents')->where('id', $intent->value)
            ->lockForUpdate()->first();
        // Keep the paired path in the same intent -> occurrence lock order as claimIntent().
        $occurrenceRow = DB::table('communication_notification_schedule_occurrences')
            ->where('id', $occurrence->value)->lockForUpdate()->first();
        if ($occurrenceRow === null || $intentRow === null
            || $intentRow->occurrence_id !== $occurrence->value
            || $intentRow->policy_version_id !== $occurrenceRow->policy_version_id
            || $intentRow->state !== NotificationIntentState::Pending->value) {
            throw new InvalidArgumentException('Notification occurrence and intent claim binding is unavailable.');
        }
        $occurrenceRevision = $this->timing->claimOccurrence(
            $occurrence, $worker, $occurrenceLeaseUntil, $reason,
        );
        $intentRevision = $this->timing->claimIntent(
            $intent, $worker, $intentLeaseUntil, $reason,
        );

        return ['occurrence_revision' => $occurrenceRevision, 'intent_revision' => $intentRevision];
    }

    public function claimDeliveryForCompletedIntent(
        CanonicalIdentifier $delivery,
        CanonicalIdentifier $worker,
        CarbonImmutable $leaseUntil,
        string $reason,
    ): int {
        $this->requireTransaction();
        $this->requireReason($reason);
        $deliveryRow = DB::table('communication_notification_deliveries')->where('id', $delivery->value)
            ->lockForUpdate()->first();
        if ($deliveryRow === null || $deliveryRow->source_intent_id === null) {
            throw new InvalidArgumentException('Notification delivery claim binding is unavailable.');
        }
        $intentRow = DB::table('communication_notification_intents')->where('id', $deliveryRow->source_intent_id)
            ->lockForUpdate()->first();
        if ($intentRow === null || $intentRow->state !== NotificationIntentState::Completed->value
            || $intentRow->occurrence_id !== $deliveryRow->source_occurrence_id
            || $intentRow->policy_version_id !== $deliveryRow->policy_version_id) {
            throw new InvalidArgumentException('Completed notification intent is unavailable for delivery claim.');
        }

        return $this->deliveries->claimPending($delivery, $worker, $leaseUntil, $reason);
    }

    /** @return array{occurrence_revision:int,intent_revision:int} */
    public function releaseExpiredOccurrenceAndIntent(
        CanonicalIdentifier $occurrence,
        int $expectedOccurrenceRevision,
        CanonicalIdentifier $intent,
        int $expectedIntentRevision,
        CanonicalIdentifier $actor,
        string $reason,
    ): array {
        $this->requireTransaction();
        $this->requireReason($reason);
        $intentRow = DB::table('communication_notification_intents')
            ->where('id', $intent->value)->lockForUpdate()->first();
        // Recovery must use the same intent -> occurrence lock order as claimIntent().
        $occurrenceRow = DB::table('communication_notification_schedule_occurrences')
            ->where('id', $occurrence->value)->lockForUpdate()->first();
        if ($occurrenceRow === null || $intentRow === null
            || $intentRow->occurrence_id !== $occurrence->value
            || $intentRow->policy_version_id !== $occurrenceRow->policy_version_id
            || $occurrenceRow->state !== NotificationScheduleOccurrenceState::Processing->value
            || $intentRow->state !== NotificationIntentState::Processing->value
            || (int) $occurrenceRow->revision !== $expectedOccurrenceRevision
            || (int) $intentRow->revision !== $expectedIntentRevision
            || ! is_string($occurrenceRow->claimed_by ?? null)
            || ! is_string($intentRow->claimed_by ?? null)
            || $occurrenceRow->claimed_by !== $intentRow->claimed_by
            || $occurrenceRow->claimed_until === null || $intentRow->claimed_until === null
            || CarbonImmutable::parse((string) $occurrenceRow->claimed_until)->greaterThan(CarbonImmutable::now())
            || CarbonImmutable::parse((string) $intentRow->claimed_until)->greaterThan(CarbonImmutable::now())) {
            throw new InvalidArgumentException('Expired notification occurrence and intent claims are unavailable or stale.');
        }

        return [
            'occurrence_revision' => $this->timing->releaseExpiredOccurrence(
                $occurrence, $expectedOccurrenceRevision, $actor, $reason,
            ),
            'intent_revision' => $this->timing->releaseExpiredIntent(
                $intent, $expectedIntentRevision, $actor, $reason,
            ),
        ];
    }

    /** Expires a pending occurrence and its pending intent together at the validity boundary. */
    /** @return array{occurrence_revision:int|null,intent_revision:int|null} */
    public function expirePendingOccurrenceAndIntentIfDue(
        CanonicalIdentifier $occurrence,
        int $expectedOccurrenceRevision,
        CanonicalIdentifier $intent,
        int $expectedIntentRevision,
        CarbonImmutable $now,
        CanonicalIdentifier $actor,
        string $reason,
    ): array {
        $this->requireTransaction();
        $this->requireReason($reason);
        $intentRow = DB::table('communication_notification_intents')
            ->where('id', $intent->value)->lockForUpdate()->first();
        // Expiry must use the same intent -> occurrence lock order as claimIntent().
        $occurrenceRow = DB::table('communication_notification_schedule_occurrences')
            ->where('id', $occurrence->value)->lockForUpdate()->first();
        if ($occurrenceRow === null || $intentRow === null
            || $intentRow->occurrence_id !== $occurrence->value
            || $intentRow->policy_version_id !== $occurrenceRow->policy_version_id
            || ! is_numeric($occurrenceRow->revision ?? null)
            || (int) $occurrenceRow->revision !== $expectedOccurrenceRevision
            || ! is_numeric($intentRow->revision ?? null)
            || (int) $intentRow->revision !== $expectedIntentRevision) {
            throw new InvalidArgumentException('Notification expiry binding is unavailable or stale.');
        }
        if ($intentRow->state !== NotificationIntentState::Pending->value
            || ! in_array($occurrenceRow->state, [
                NotificationScheduleOccurrenceState::Pending->value,
                NotificationScheduleOccurrenceState::Expired->value,
            ], true)) {
            return ['occurrence_revision' => null, 'intent_revision' => null];
        }

        $occurrenceRevision = $this->timing->expireOccurrenceIfDue(
            $occurrence, $expectedOccurrenceRevision, $now, $actor, $reason,
        );
        $intentRevision = $occurrenceRevision === null
            && $occurrenceRow->state !== NotificationScheduleOccurrenceState::Expired->value
            ? null
            : $this->timing->expireIntentForExpiredOccurrence(
                $intent, $expectedIntentRevision, $actor, $reason,
            );

        return ['occurrence_revision' => $occurrenceRevision, 'intent_revision' => $intentRevision];
    }

    public function expirePendingDeliveryIfDue(
        CanonicalIdentifier $delivery,
        int $expectedRevision,
        CarbonImmutable $now,
        CanonicalIdentifier $actor,
        string $reason,
    ): ?int {
        $this->requireTransaction();
        $this->requireReason($reason);

        return $this->deliveries->expirePendingIfDue($delivery, $expectedRevision, $now, $actor, $reason);
    }

    public function prepareClaimedAttempt(
        CanonicalIdentifier $delivery,
        int $expectedDeliveryRevision,
        CanonicalIdentifier $worker,
        CanonicalIdentifier $actor,
        string $reason,
        ?ProviderRouteSelectionCandidate $route = null,
    ): CanonicalIdentifier {
        $this->requireTransaction();
        $this->requireReason($reason);
        $this->assertLiveDeliveryClaim($delivery, $expectedDeliveryRevision, $worker);

        return $this->deliveries->prepareAttempt($delivery, $expectedDeliveryRevision, $actor, $reason, $route);
    }

    public function beginClaimedAttempt(
        CanonicalIdentifier $attempt,
        int $expectedAttemptRevision,
        CanonicalIdentifier $worker,
        CanonicalIdentifier $actor,
        string $reason,
    ): int {
        $this->requireTransaction();
        $this->requireReason($reason);
        $attemptRow = DB::table('communication_notification_delivery_attempts')->where('id', $attempt->value)
            ->lockForUpdate()->first();
        if ($attemptRow === null) {
            throw new InvalidArgumentException('Notification attempt is unavailable for worker begin.');
        }
        $this->assertLiveDeliveryClaim(
            CanonicalIdentifier::fromString($attemptRow->delivery_id),
            (int) DB::table('communication_notification_deliveries')->where('id', $attemptRow->delivery_id)
                ->value('revision'),
            $worker,
        );

        return $this->deliveries->beginAttempt($attempt, $expectedAttemptRevision, $actor, $reason);
    }

    private function assertLiveDeliveryClaim(
        CanonicalIdentifier $delivery,
        int $expectedRevision,
        CanonicalIdentifier $worker,
    ): void {
        $row = DB::table('communication_notification_deliveries')->where('id', $delivery->value)
            ->lockForUpdate()->first();
        if ($row === null || $row->state !== NotificationDeliveryState::Processing->value
            || ! is_numeric($row->revision ?? null) || (int) $row->revision !== $expectedRevision
            || $row->claimed_by !== $worker->value || $row->claimed_until === null
            || CarbonImmutable::parse((string) $row->claimed_until)->lessThanOrEqualTo(CarbonImmutable::now())) {
            throw new InvalidArgumentException('Live notification delivery claim is unavailable or stale.');
        }
    }

    private function requireTransaction(): void
    {
        if (DB::transactionLevel() < 1) {
            throw new InvalidArgumentException('Notification worker claim work requires its owning transaction.');
        }
    }

    private function requireReason(string $reason): void
    {
        if ($reason === '' || trim($reason) !== $reason || mb_strlen($reason) > 500) {
            throw new InvalidArgumentException('Notification worker claim reason is invalid.');
        }
    }
}

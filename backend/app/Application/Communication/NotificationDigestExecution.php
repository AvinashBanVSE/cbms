<?php

declare(strict_types=1);

namespace App\Application\Communication;

use App\Shared\Identity\CanonicalIdentifier;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/** Finalizes one closed digest plan into durable work; it never dispatches externally. */
final class NotificationDigestExecution
{
    public function __construct(
        private readonly NotificationTimingLedger $timing,
        private readonly NotificationDeliveryLedger $deliveries,
    ) {}

    public function materializeClosedCollection(
        CanonicalIdentifier $collection,
        CanonicalIdentifier $delivery,
        string $channel,
        CarbonImmutable $validUntil,
        CanonicalIdentifier $actor,
        string $reason,
    ): void {
        $this->requireTransaction();
        if (preg_match('/^[a-z][a-z0-9_.-]{0,99}$/D', $channel) !== 1
            || $validUntil->lessThanOrEqualTo(CarbonImmutable::now())) {
            throw new InvalidArgumentException('Notification digest delivery boundary is unavailable.');
        }
        if ($reason === '' || trim($reason) !== $reason || mb_strlen($reason) > 500) {
            throw new InvalidArgumentException('Notification digest operation reason is invalid.');
        }
        $collectionRow = DB::table('communication_notification_digest_collections')
            ->where('id', $collection->value)->lockForUpdate()->first();
        if ($collectionRow === null || $collectionRow->state !== NotificationDigestCollectionState::Closed->value
            || $collectionRow->source_intent_id === null) {
            throw new InvalidArgumentException('Closed notification digest collection is unavailable.');
        }
        $intentRow = DB::table('communication_notification_intents')->where('id', $collectionRow->source_intent_id)
            ->lockForUpdate()->first();
        if ($intentRow === null || $intentRow->occurrence_id !== $collectionRow->occurrence_id
            || $intentRow->policy_version_id !== $collectionRow->policy_version_id) {
            throw new InvalidArgumentException('Notification digest intent binding is unavailable.');
        }
        $deliveryKey = 'digest_collection_'.$collection->value;
        if ($intentRow->state === NotificationIntentState::Completed->value) {
            $existing = DB::table('communication_notification_deliveries')->where('id', $delivery->value)
                ->where('idempotency_key', $deliveryKey)->where('source_intent_id', $intentRow->id)->first();
            if ($existing !== null
                && $existing->source_occurrence_id === $collectionRow->occurrence_id
                && $existing->policy_version_id === $collectionRow->policy_version_id
                && $existing->recipient_reference === $collectionRow->recipient_reference
                && $existing->purpose === $intentRow->purpose
                && $existing->channel === $channel
                && $existing->valid_until !== null
                && CarbonImmutable::parse((string) $existing->valid_until)->equalTo($validUntil)) {
                return;
            }
            throw new InvalidArgumentException('Completed notification digest intent has inconsistent delivery work.');
        }
        if ($intentRow->state !== NotificationIntentState::Processing->value) {
            throw new InvalidArgumentException('Processing notification digest intent is unavailable.');
        }
        $occurrenceRow = DB::table('communication_notification_schedule_occurrences')
            ->where('id', $collectionRow->occurrence_id)->lockForUpdate()->first();
        if ($occurrenceRow === null || $occurrenceRow->state !== NotificationScheduleOccurrenceState::Processing->value) {
            throw new InvalidArgumentException('Processing notification occurrence is unavailable for digest completion.');
        }
        $this->deliveries->materializePending(
            $delivery,
            CanonicalIdentifier::fromString($collectionRow->occurrence_id),
            CanonicalIdentifier::fromString($collectionRow->policy_version_id),
            $collectionRow->recipient_reference,
            $intentRow->purpose,
            $channel,
            $deliveryKey,
            $validUntil,
            $actor,
            $reason,
            CanonicalIdentifier::fromString($intentRow->id),
        );
        $this->timing->transitionIntent(
            CanonicalIdentifier::fromString($intentRow->id), (int) $intentRow->revision,
            NotificationIntentState::Completed, $actor, $reason,
        );
        $this->timing->transitionOccurrence(
            CanonicalIdentifier::fromString($occurrenceRow->id), (int) $occurrenceRow->revision,
            NotificationScheduleOccurrenceState::Completed, $actor, $reason,
        );
    }

    private function requireTransaction(): void
    {
        if (DB::transactionLevel() < 1) {
            throw new InvalidArgumentException('Notification digest execution requires its owning transaction.');
        }
    }
}

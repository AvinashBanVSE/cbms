<?php

declare(strict_types=1);

namespace App\Application\Communication;

use App\Shared\Database\DatabaseRow;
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
        if ($collectionRow === null || DatabaseRow::string($collectionRow, 'state') !== NotificationDigestCollectionState::Closed->value
            || DatabaseRow::nullableString($collectionRow, 'source_intent_id') === null) {
            throw new InvalidArgumentException('Closed notification digest collection is unavailable.');
        }
        $collectionSourceIntent = DatabaseRow::string($collectionRow, 'source_intent_id');
        $collectionOccurrence = DatabaseRow::string($collectionRow, 'occurrence_id');
        $collectionPolicyVersion = DatabaseRow::string($collectionRow, 'policy_version_id');
        $collectionRecipient = DatabaseRow::string($collectionRow, 'recipient_reference');
        $intentRow = DB::table('communication_notification_intents')->where('id', $collectionSourceIntent)
            ->lockForUpdate()->first();
        if ($intentRow === null || DatabaseRow::string($intentRow, 'occurrence_id') !== $collectionOccurrence
            || DatabaseRow::string($intentRow, 'policy_version_id') !== $collectionPolicyVersion) {
            throw new InvalidArgumentException('Notification digest intent binding is unavailable.');
        }
        $deliveryKey = 'digest_collection_'.$collection->value;
        $intentId = DatabaseRow::string($intentRow, 'id');
        $intentState = DatabaseRow::string($intentRow, 'state');
        $intentPurpose = DatabaseRow::string($intentRow, 'purpose');
        if ($intentState === NotificationIntentState::Completed->value) {
            $existing = DB::table('communication_notification_deliveries')->where('id', $delivery->value)
                ->where('idempotency_key', $deliveryKey)->where('source_intent_id', $intentId)->first();
            if ($existing !== null
                && DatabaseRow::string($existing, 'source_occurrence_id') === $collectionOccurrence
                && DatabaseRow::string($existing, 'policy_version_id') === $collectionPolicyVersion
                && DatabaseRow::string($existing, 'recipient_reference') === $collectionRecipient
                && DatabaseRow::string($existing, 'purpose') === $intentPurpose
                && DatabaseRow::string($existing, 'channel') === $channel
                && DatabaseRow::nullableString($existing, 'valid_until') !== null
                && CarbonImmutable::parse(DatabaseRow::string($existing, 'valid_until'))->equalTo($validUntil)) {
                return;
            }
            throw new InvalidArgumentException('Completed notification digest intent has inconsistent delivery work.');
        }
        if ($intentState !== NotificationIntentState::Processing->value) {
            throw new InvalidArgumentException('Processing notification digest intent is unavailable.');
        }
        $occurrenceRow = DB::table('communication_notification_schedule_occurrences')
            ->where('id', $collectionRow->occurrence_id)->lockForUpdate()->first();
        if ($occurrenceRow === null || DatabaseRow::string($occurrenceRow, 'state') !== NotificationScheduleOccurrenceState::Processing->value) {
            throw new InvalidArgumentException('Processing notification occurrence is unavailable for digest completion.');
        }
        $this->deliveries->materializePending(
            $delivery,
            CanonicalIdentifier::fromString($collectionOccurrence),
            CanonicalIdentifier::fromString($collectionPolicyVersion),
            $collectionRecipient,
            $intentPurpose,
            $channel,
            $deliveryKey,
            $validUntil,
            $actor,
            $reason,
            CanonicalIdentifier::fromString($intentId),
        );
        $this->timing->transitionIntent(
            CanonicalIdentifier::fromString($intentId), DatabaseRow::integer($intentRow, 'revision'),
            NotificationIntentState::Completed, $actor, $reason,
        );
        $this->timing->transitionOccurrence(
            CanonicalIdentifier::fromString(DatabaseRow::string($occurrenceRow, 'id')), DatabaseRow::integer($occurrenceRow, 'revision'),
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

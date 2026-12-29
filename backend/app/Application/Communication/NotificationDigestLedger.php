<?php

declare(strict_types=1);

namespace App\Application\Communication;

use App\Shared\Identity\CanonicalIdentifier;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use JsonException;

/** Persists bounded digest membership; it does not render, dispatch or mutate source records. */
final class NotificationDigestLedger
{
    public function openCollection(
        CanonicalIdentifier $collection,
        CanonicalIdentifier $occurrence,
        CanonicalIdentifier $intent,
        CanonicalIdentifier $policyVersion,
        string $recipientReference,
        CarbonImmutable $windowStart,
        CarbonImmutable $windowEnd,
        string $idempotencyKey,
        CanonicalIdentifier $actor,
        string $reason,
    ): void {
        $this->requireTransaction();
        $this->requireReference($recipientReference, 150, 'Notification digest recipient is unavailable.');
        $this->requireIdempotencyKey($idempotencyKey);
        $this->requireReason($reason);
        if ($windowEnd->lessThanOrEqualTo($windowStart)) {
            throw new InvalidArgumentException('Notification digest window is unavailable.');
        }
        $existing = DB::table('communication_notification_digest_collections')
            ->where('idempotency_key', $idempotencyKey)->lockForUpdate()->first();
        if ($existing !== null) {
            if ($existing->id !== $collection->value || $existing->occurrence_id !== $occurrence->value
                || $existing->source_intent_id !== $intent->value
                || $existing->policy_version_id !== $policyVersion->value
                || $existing->recipient_reference !== $recipientReference
                || ! CarbonImmutable::parse((string) $existing->window_start)->equalTo($windowStart)
                || ! CarbonImmutable::parse((string) $existing->window_end)->equalTo($windowEnd)) {
                throw new InvalidArgumentException('Notification digest idempotency binding conflicts.');
            }

            return;
        }
        $this->validateIntentBinding($intent, $occurrence, $policyVersion);
        if (DB::table('communication_notification_digest_collections')->where('id', $collection->value)->exists()) {
            throw new InvalidArgumentException('Notification digest collection identity already exists.');
        }
        $now = now();
        DB::table('communication_notification_digest_collections')->insert([
            'id' => $collection->value, 'occurrence_id' => $occurrence->value,
            'source_intent_id' => $intent->value,
            'policy_version_id' => $policyVersion->value, 'recipient_reference' => $recipientReference,
            'window_start' => $windowStart, 'window_end' => $windowEnd,
            'idempotency_key' => $idempotencyKey, 'state' => NotificationDigestCollectionState::Open->value,
            'revision' => 1, 'actor_reference' => $actor->value, 'reason' => $reason,
            'created_at' => $now, 'updated_at' => $now,
        ]);
        $this->history($collection->value, 1, null, NotificationDigestCollectionState::Open->value,
            $actor, $reason, ['id' => $collection->value, 'occurrence_id' => $occurrence->value,
                'source_intent_id' => $intent->value,
                'policy_version_id' => $policyVersion->value, 'recipient_reference' => $recipientReference,
                'window_start' => $windowStart->toIso8601String(), 'window_end' => $windowEnd->toIso8601String(),
                'state' => NotificationDigestCollectionState::Open->value, 'revision' => 1]);
    }

    public function addItem(
        CanonicalIdentifier $collection,
        CanonicalIdentifier $eventOccurrence,
        string $itemReference,
        string $membershipKey,
        CanonicalIdentifier $actor,
        string $reason,
    ): void {
        $this->requireTransaction();
        $this->requireReference($itemReference, 200, 'Notification digest item reference is unavailable.');
        $this->requireIdempotencyKey($membershipKey);
        $this->requireReason($reason);
        $row = DB::table('communication_notification_digest_collections')->where('id', $collection->value)
            ->lockForUpdate()->first();
        if ($row === null || $row->state !== NotificationDigestCollectionState::Open->value) {
            throw new InvalidArgumentException('Open notification digest collection is unavailable.');
        }
        $existing = DB::table('communication_notification_digest_items')
            ->where('collection_id', $collection->value)->where('membership_key', $membershipKey)
            ->lockForUpdate()->first();
        if ($existing !== null) {
            if ($existing->event_occurrence_id !== $eventOccurrence->value
                || $existing->item_reference !== $itemReference) {
                throw new InvalidArgumentException('Notification digest membership conflicts.');
            }

            return;
        }
        DB::table('communication_notification_digest_items')->insert([
            'id' => CanonicalIdentifier::generate()->value, 'collection_id' => $collection->value,
            'event_occurrence_id' => $eventOccurrence->value, 'item_reference' => $itemReference,
            'membership_key' => $membershipKey, 'actor_reference' => $actor->value,
            'reason' => $reason, 'added_at' => now(),
        ]);
    }

    public function closeCollection(
        CanonicalIdentifier $collection,
        int $expectedRevision,
        CanonicalIdentifier $actor,
        string $reason,
    ): int {
        return $this->transition($collection, $expectedRevision, NotificationDigestCollectionState::Closed,
            $actor, $reason);
    }

    public function cancelCollection(
        CanonicalIdentifier $collection,
        int $expectedRevision,
        CanonicalIdentifier $actor,
        string $reason,
    ): int {
        return $this->transition($collection, $expectedRevision, NotificationDigestCollectionState::Cancelled,
            $actor, $reason);
    }

    private function transition(
        CanonicalIdentifier $collection,
        int $expectedRevision,
        NotificationDigestCollectionState $next,
        CanonicalIdentifier $actor,
        string $reason,
    ): int {
        $this->requireTransaction();
        $this->requireReason($reason);
        $row = DB::table('communication_notification_digest_collections')->where('id', $collection->value)
            ->lockForUpdate()->first();
        if ($row === null || ! is_numeric($row->revision ?? null)
            || (int) $row->revision !== $expectedRevision) {
            throw new InvalidArgumentException('Notification digest collection is unavailable or stale.');
        }
        $current = NotificationDigestCollectionState::from((string) $row->state);
        if (! $current->allowsTransitionTo($next)) {
            throw new InvalidArgumentException('Notification digest collection transition is unavailable.');
        }
        $revision = $expectedRevision + 1;
        $this->history((string) $row->id, $revision, $current->value, $next->value, $actor, $reason,
            ['id' => $row->id, 'occurrence_id' => $row->occurrence_id,
                'source_intent_id' => $row->source_intent_id,
                'policy_version_id' => $row->policy_version_id, 'recipient_reference' => $row->recipient_reference,
                'window_start' => (string) $row->window_start, 'window_end' => (string) $row->window_end,
                'state' => $next->value, 'revision' => $revision]);
        DB::table('communication_notification_digest_collections')->where('id', $row->id)->update([
            'state' => $next->value, 'revision' => $revision, 'actor_reference' => $actor->value,
            'reason' => $reason, 'updated_at' => now(),
        ]);

        return $revision;
    }

    private function validateIntentBinding(CanonicalIdentifier $intent, CanonicalIdentifier $occurrence,
        CanonicalIdentifier $policyVersion): void
    {
        $row = DB::table('communication_notification_intents')->where('id', $intent->value)
            ->lockForUpdate()->first();
        if ($row === null || $row->state !== NotificationIntentState::Processing->value
            || $row->occurrence_id !== $occurrence->value || $row->policy_version_id !== $policyVersion->value) {
            throw new InvalidArgumentException('Processing notification intent binding is unavailable for digest collection.');
        }
    }

    /** @param array<string,mixed> $snapshot */
    private function history(string $id, int $revision, ?string $from, string $to,
        CanonicalIdentifier $actor, string $reason, array $snapshot): void
    {
        DB::table('communication_notification_digest_collection_history')->insert([
            'id' => CanonicalIdentifier::generate()->value, 'collection_id' => $id,
            'revision' => $revision, 'from_state' => $from, 'to_state' => $to,
            'actor_reference' => $actor->value, 'reason' => $reason,
            'snapshot' => $this->json($snapshot), 'recorded_at' => now(),
        ]);
    }

    private function requireTransaction(): void
    {
        if (DB::transactionLevel() < 1) {
            throw new InvalidArgumentException('Notification digest work requires its owning transaction.');
        }
    }

    private function requireReference(string $value, int $max, string $message): void
    {
        if ($value === '' || trim($value) !== $value || mb_strlen($value) > $max || preg_match('/[\r\n\x00]/', $value)) {
            throw new InvalidArgumentException($message);
        }
    }

    private function requireIdempotencyKey(string $value): void
    {
        if (preg_match('/^[A-Za-z0-9][A-Za-z0-9_.:-]{0,199}$/D', $value) !== 1) {
            throw new InvalidArgumentException('Notification digest membership key is unavailable.');
        }
    }

    private function requireReason(string $reason): void
    {
        if ($reason === '' || trim($reason) !== $reason || mb_strlen($reason) > 500) {
            throw new InvalidArgumentException('Notification digest operation reason is invalid.');
        }
    }

    /** @param array<string,mixed> $value */
    private function json(array $value): string
    {
        try {
            return json_encode($value, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new InvalidArgumentException('Notification digest history is unavailable.', previous: $exception);
        }
    }
}

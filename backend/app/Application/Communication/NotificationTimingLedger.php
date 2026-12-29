<?php

declare(strict_types=1);

namespace App\Application\Communication;

use App\Shared\Database\DatabaseRow;
use App\Shared\Identity\CanonicalIdentifier;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use JsonException;

/** Persists bounded scheduling and intent work without dispatching or mutating business data. */
final class NotificationTimingLedger
{
    public function materializeOccurrence(
        CanonicalIdentifier $occurrence,
        CanonicalIdentifier $policyVersion,
        string $idempotencyKey,
        CarbonImmutable $scheduledFor,
        ?CarbonImmutable $validUntil,
        CanonicalIdentifier $actor,
        string $reason,
    ): void {
        $this->requireTransaction();
        $this->requireIdempotencyKey($idempotencyKey);
        $this->requireReason($reason);
        if ($validUntil !== null && $validUntil->lessThanOrEqualTo($scheduledFor)) {
            throw new InvalidArgumentException('Notification occurrence validity is unavailable.');
        }
        $existing = DB::table('communication_notification_schedule_occurrences')
            ->where('idempotency_key', $idempotencyKey)->lockForUpdate()->first();
        if ($existing !== null) {
            $existingValidUntil = DatabaseRow::nullableString($existing, 'valid_until');
            if (DatabaseRow::string($existing, 'id') !== $occurrence->value
                || DatabaseRow::string($existing, 'policy_version_id') !== $policyVersion->value
                || ! CarbonImmutable::parse(DatabaseRow::string($existing, 'scheduled_for'))->equalTo($scheduledFor)
                || ! (($existingValidUntil === null && $validUntil === null)
                    || ($existingValidUntil !== null && $validUntil !== null
                        && CarbonImmutable::parse($existingValidUntil)->equalTo($validUntil)))) {
                throw new InvalidArgumentException('Notification occurrence idempotency binding conflicts.');
            }

            return;
        }
        if (DB::table('communication_notification_schedule_occurrences')->where('id', $occurrence->value)->exists()) {
            throw new InvalidArgumentException('Notification occurrence identity already exists.');
        }
        $now = now();
        DB::table('communication_notification_schedule_occurrences')->insert([
            'id' => $occurrence->value, 'policy_version_id' => $policyVersion->value,
            'idempotency_key' => $idempotencyKey, 'scheduled_for' => $scheduledFor,
            'eligible_from' => $scheduledFor, 'valid_until' => $validUntil,
            'state' => NotificationScheduleOccurrenceState::Pending->value, 'revision' => 1,
            'claimed_by' => null, 'claimed_until' => null, 'actor_reference' => $actor->value,
            'reason' => $reason, 'created_at' => $now, 'updated_at' => $now,
        ]);
        $this->occurrenceHistory(
            $occurrence->value, 1, null, NotificationScheduleOccurrenceState::Pending->value,
            $actor, $reason, $this->occurrenceSnapshot($occurrence->value, $policyVersion->value,
                $idempotencyKey, NotificationScheduleOccurrenceState::Pending->value, 1),
        );
    }

    public function claimOccurrence(
        CanonicalIdentifier $occurrence,
        CanonicalIdentifier $worker,
        CarbonImmutable $leaseUntil,
        string $reason,
    ): int {
        $this->requireTransaction();
        $this->requireReason($reason);
        if ($leaseUntil->lessThanOrEqualTo(CarbonImmutable::now())) {
            throw new InvalidArgumentException('Notification occurrence claim lease is unavailable.');
        }
        $row = DB::table('communication_notification_schedule_occurrences')->where('id', $occurrence->value)
            ->lockForUpdate()->first();
        $rowValidUntil = $row === null ? null : DatabaseRow::nullableString($row, 'valid_until');
        if ($row === null || DatabaseRow::string($row, 'state') !== NotificationScheduleOccurrenceState::Pending->value
            || CarbonImmutable::parse(DatabaseRow::string($row, 'scheduled_for'))->greaterThan(CarbonImmutable::now())
            || ($rowValidUntil !== null && CarbonImmutable::parse($rowValidUntil)->lessThanOrEqualTo(CarbonImmutable::now()))
            || DatabaseRow::nullableString($row, 'claimed_by') !== null
            || DatabaseRow::nullableString($row, 'claimed_until') !== null) {
            throw new InvalidArgumentException('Due notification occurrence is unavailable.');
        }
        $revision = DatabaseRow::integer($row, 'revision') + 1;
        $rowId = DatabaseRow::string($row, 'id');
        $rowState = DatabaseRow::string($row, 'state');
        $this->occurrenceHistory($rowId, $revision, $rowState,
            NotificationScheduleOccurrenceState::Processing->value, $worker, $reason,
            $this->rowSnapshot($row, NotificationScheduleOccurrenceState::Processing->value, $revision));
        DB::table('communication_notification_schedule_occurrences')->where('id', $rowId)->update([
            'state' => NotificationScheduleOccurrenceState::Processing->value, 'revision' => $revision,
            'claimed_by' => $worker->value, 'claimed_until' => $leaseUntil,
            'actor_reference' => $worker->value, 'reason' => $reason, 'updated_at' => now(),
        ]);

        return $revision;
    }

    public function transitionOccurrence(
        CanonicalIdentifier $occurrence,
        int $expectedRevision,
        NotificationScheduleOccurrenceState $next,
        CanonicalIdentifier $actor,
        string $reason,
    ): int {
        $this->requireTransaction();
        $this->requireReason($reason);
        $row = DB::table('communication_notification_schedule_occurrences')->where('id', $occurrence->value)
            ->lockForUpdate()->first();
        if ($row === null || DatabaseRow::integer($row, 'revision') !== $expectedRevision) {
            throw new InvalidArgumentException('Notification occurrence is unavailable or stale.');
        }
        $current = NotificationScheduleOccurrenceState::from(DatabaseRow::string($row, 'state'));
        if ($next === NotificationScheduleOccurrenceState::Processing) {
            throw new InvalidArgumentException('Notification occurrence processing requires its guarded claim path.');
        }
        if ($next === NotificationScheduleOccurrenceState::Pending
            && $current === NotificationScheduleOccurrenceState::Processing) {
            throw new InvalidArgumentException('Notification occurrence requeue requires its guarded release path.');
        }

        return $this->transitionOccurrenceLocked($row, $expectedRevision, $next, $actor, $reason);
    }

    /** Requeue only an expired processing claim through the guarded recovery path. */
    public function releaseExpiredOccurrence(
        CanonicalIdentifier $occurrence,
        int $expectedRevision,
        CanonicalIdentifier $actor,
        string $reason,
    ): int {
        $this->requireTransaction();
        $this->requireReason($reason);
        $row = DB::table('communication_notification_schedule_occurrences')->where('id', $occurrence->value)
            ->lockForUpdate()->first();
        $claimedBy = $row === null ? null : DatabaseRow::nullableString($row, 'claimed_by');
        $claimedUntil = $row === null ? null : DatabaseRow::nullableString($row, 'claimed_until');
        if ($row === null || DatabaseRow::string($row, 'state') !== NotificationScheduleOccurrenceState::Processing->value
            || DatabaseRow::integer($row, 'revision') !== $expectedRevision
            || $claimedBy === null || $claimedBy === '' || $claimedUntil === null
            || CarbonImmutable::parse($claimedUntil)->greaterThan(CarbonImmutable::now())) {
            throw new InvalidArgumentException('Expired notification occurrence claim is unavailable or stale.');
        }

        return $this->transitionOccurrenceLocked(
            $row, $expectedRevision, NotificationScheduleOccurrenceState::Pending, $actor, $reason,
        );
    }

    private function transitionOccurrenceLocked(
        object $row,
        int $expectedRevision,
        NotificationScheduleOccurrenceState $next,
        CanonicalIdentifier $actor,
        string $reason,
    ): int {
        $current = NotificationScheduleOccurrenceState::from(DatabaseRow::string($row, 'state'));
        if (! $current->allowsTransitionTo($next)) {
            throw new InvalidArgumentException('Notification occurrence transition is unavailable.');
        }
        $revision = $expectedRevision + 1;
        $rowId = DatabaseRow::string($row, 'id');
        $this->occurrenceHistory($rowId, $revision, $current->value, $next->value,
            $actor, $reason, $this->rowSnapshot($row, $next->value, $revision));
        DB::table('communication_notification_schedule_occurrences')->where('id', $rowId)->update([
            'state' => $next->value, 'revision' => $revision,
            'claimed_by' => $next === NotificationScheduleOccurrenceState::Processing ? DatabaseRow::nullableString($row, 'claimed_by') : null,
            'claimed_until' => $next === NotificationScheduleOccurrenceState::Processing ? DatabaseRow::nullableString($row, 'claimed_until') : null,
            'actor_reference' => $actor->value, 'reason' => $reason, 'updated_at' => now(),
        ]);

        return $revision;
    }

    /** Marks a pending occurrence expired only after its immutable validity boundary has passed. */
    public function expireOccurrenceIfDue(
        CanonicalIdentifier $occurrence,
        int $expectedRevision,
        CarbonImmutable $now,
        CanonicalIdentifier $actor,
        string $reason,
    ): ?int {
        $this->requireTransaction();
        $this->requireReason($reason);
        $row = DB::table('communication_notification_schedule_occurrences')->where('id', $occurrence->value)
            ->lockForUpdate()->first();
        if ($row === null || DatabaseRow::integer($row, 'revision') !== $expectedRevision) {
            throw new InvalidArgumentException('Notification occurrence is unavailable or stale.');
        }
        $validUntil = DatabaseRow::nullableString($row, 'valid_until');
        if (DatabaseRow::string($row, 'state') !== NotificationScheduleOccurrenceState::Pending->value
            || $validUntil === null || CarbonImmutable::parse($validUntil)->greaterThan($now->utc())) {
            return null;
        }

        return $this->transitionOccurrence(
            $occurrence, $expectedRevision, NotificationScheduleOccurrenceState::Expired, $actor, $reason,
        );
    }

    /** Expires a pending intent only when its bound occurrence is already terminally expired. */
    public function expireIntentForExpiredOccurrence(
        CanonicalIdentifier $intent,
        int $expectedRevision,
        CanonicalIdentifier $actor,
        string $reason,
    ): ?int {
        $this->requireTransaction();
        $this->requireReason($reason);
        $row = DB::table('communication_notification_intents')->where('id', $intent->value)
            ->lockForUpdate()->first();
        if ($row === null || DatabaseRow::integer($row, 'revision') !== $expectedRevision) {
            throw new InvalidArgumentException('Notification intent is unavailable or stale.');
        }
        // Keep direct expiry in the same intent -> occurrence lock order as claimIntent().
        $occurrence = DB::table('communication_notification_schedule_occurrences')
            ->where('id', DatabaseRow::string($row, 'occurrence_id'))->lockForUpdate()->first();
        if ($occurrence === null || DatabaseRow::string($row, 'occurrence_id') !== DatabaseRow::string($occurrence, 'id')
            || DatabaseRow::string($row, 'policy_version_id') !== DatabaseRow::string($occurrence, 'policy_version_id')) {
            throw new InvalidArgumentException('Notification intent occurrence binding is unavailable.');
        }
        if (DatabaseRow::string($row, 'state') !== NotificationIntentState::Pending->value
            || DatabaseRow::string($occurrence, 'state') !== NotificationScheduleOccurrenceState::Expired->value) {
            return null;
        }

        return $this->transitionIntent(
            $intent, $expectedRevision, NotificationIntentState::Expired, $actor, $reason,
        );
    }

    public function materializeIntent(
        CanonicalIdentifier $intent,
        CanonicalIdentifier $occurrence,
        CanonicalIdentifier $policyVersion,
        string $purpose,
        string $idempotencyKey,
        CanonicalIdentifier $actor,
        string $reason,
    ): void {
        $this->requireTransaction();
        $this->requireIdentifier($purpose, 'Notification intent purpose is unavailable.');
        $this->requireIdempotencyKey($idempotencyKey);
        $this->requireReason($reason);
        // Keep the paired intent -> occurrence lock order consistent with
        // claim, expiry and recovery paths. This prevents materialization
        // from acquiring the two lifecycle locks in the reverse order.
        $existing = DB::table('communication_notification_intents')
            ->where('idempotency_key', $idempotencyKey)->lockForUpdate()->first();
        $source = DB::table('communication_notification_schedule_occurrences')->where('id', $occurrence->value)
            ->lockForUpdate()->first();
        if ($source === null || DatabaseRow::string($source, 'policy_version_id') !== $policyVersion->value
            || DatabaseRow::string($source, 'state') !== NotificationScheduleOccurrenceState::Processing->value) {
            throw new InvalidArgumentException('Processing notification occurrence is unavailable.');
        }
        if ($existing !== null) {
            if (DatabaseRow::string($existing, 'id') !== $intent->value
                || DatabaseRow::string($existing, 'occurrence_id') !== $occurrence->value
                || DatabaseRow::string($existing, 'purpose') !== $purpose) {
                throw new InvalidArgumentException('Notification intent idempotency binding conflicts.');
            }

            return;
        }
        if (DB::table('communication_notification_intents')->where('id', $intent->value)->exists()) {
            throw new InvalidArgumentException('Notification intent identity already exists.');
        }
        $now = now();
        DB::table('communication_notification_intents')->insert([
            'id' => $intent->value, 'occurrence_id' => $occurrence->value,
            'policy_version_id' => $policyVersion->value, 'purpose' => $purpose,
            'idempotency_key' => $idempotencyKey, 'state' => NotificationIntentState::Pending->value,
            'revision' => 1, 'claimed_by' => null, 'claimed_until' => null,
            'actor_reference' => $actor->value, 'reason' => $reason,
            'created_at' => $now, 'updated_at' => $now,
        ]);
        $this->intentHistory($intent->value, 1, null, NotificationIntentState::Pending->value,
            $actor, $reason, ['id' => $intent->value, 'occurrence_id' => $occurrence->value,
                'policy_version_id' => $policyVersion->value, 'purpose' => $purpose,
                'state' => NotificationIntentState::Pending->value, 'revision' => 1]);
    }

    public function claimIntent(
        CanonicalIdentifier $intent,
        CanonicalIdentifier $worker,
        CarbonImmutable $leaseUntil,
        string $reason,
    ): int {
        $this->requireTransaction();
        $this->requireReason($reason);
        if ($leaseUntil->lessThanOrEqualTo(CarbonImmutable::now())) {
            throw new InvalidArgumentException('Notification intent claim lease is unavailable.');
        }
        $row = DB::table('communication_notification_intents')->where('id', $intent->value)
            ->lockForUpdate()->first();
        if ($row === null || DatabaseRow::string($row, 'state') !== NotificationIntentState::Pending->value
            || DatabaseRow::nullableString($row, 'claimed_by') !== null
            || DatabaseRow::nullableString($row, 'claimed_until') !== null) {
            throw new InvalidArgumentException('Pending notification intent is unavailable.');
        }
        $occurrence = DB::table('communication_notification_schedule_occurrences')
            ->where('id', DatabaseRow::string($row, 'occurrence_id'))->lockForUpdate()->first();
        if ($occurrence === null
            || DatabaseRow::string($occurrence, 'policy_version_id') !== DatabaseRow::string($row, 'policy_version_id')
            || DatabaseRow::string($occurrence, 'state') !== NotificationScheduleOccurrenceState::Processing->value
            || DatabaseRow::nullableString($occurrence, 'claimed_by') !== $worker->value
            || DatabaseRow::nullableString($occurrence, 'claimed_until') === null
            || CarbonImmutable::parse(DatabaseRow::string($occurrence, 'claimed_until'))->lessThanOrEqualTo(CarbonImmutable::now())
            || (($occurrenceValidUntil = DatabaseRow::nullableString($occurrence, 'valid_until')) !== null
                && CarbonImmutable::parse($occurrenceValidUntil)->lessThanOrEqualTo(CarbonImmutable::now()))) {
            throw new InvalidArgumentException('Notification intent occurrence claim is unavailable.');
        }
        $revision = DatabaseRow::integer($row, 'revision') + 1;
        $rowId = DatabaseRow::string($row, 'id');
        $rowState = DatabaseRow::string($row, 'state');
        $this->intentHistory($rowId, $revision, $rowState,
            NotificationIntentState::Processing->value, $worker, $reason,
            $this->intentSnapshot($row, NotificationIntentState::Processing->value, $revision));
        DB::table('communication_notification_intents')->where('id', $rowId)->update([
            'state' => NotificationIntentState::Processing->value, 'revision' => $revision,
            'claimed_by' => $worker->value, 'claimed_until' => $leaseUntil,
            'actor_reference' => $worker->value, 'reason' => $reason, 'updated_at' => now(),
        ]);

        return $revision;
    }

    public function transitionIntent(
        CanonicalIdentifier $intent,
        int $expectedRevision,
        NotificationIntentState $next,
        CanonicalIdentifier $actor,
        string $reason,
    ): int {
        $this->requireTransaction();
        $this->requireReason($reason);
        $row = DB::table('communication_notification_intents')->where('id', $intent->value)
            ->lockForUpdate()->first();
        if ($row === null || DatabaseRow::integer($row, 'revision') !== $expectedRevision) {
            throw new InvalidArgumentException('Notification intent is unavailable or stale.');
        }
        $current = NotificationIntentState::from(DatabaseRow::string($row, 'state'));
        if ($next === NotificationIntentState::Processing) {
            throw new InvalidArgumentException('Notification intent processing requires its guarded claim path.');
        }
        if ($next === NotificationIntentState::Pending && $current === NotificationIntentState::Processing) {
            throw new InvalidArgumentException('Notification intent requeue requires its guarded release path.');
        }

        return $this->transitionIntentLocked($row, $expectedRevision, $next, $actor, $reason);
    }

    /** Requeue only an expired processing claim through the guarded recovery path. */
    public function releaseExpiredIntent(
        CanonicalIdentifier $intent,
        int $expectedRevision,
        CanonicalIdentifier $actor,
        string $reason,
    ): int {
        $this->requireTransaction();
        $this->requireReason($reason);
        $row = DB::table('communication_notification_intents')->where('id', $intent->value)
            ->lockForUpdate()->first();
        $claimedBy = $row === null ? null : DatabaseRow::nullableString($row, 'claimed_by');
        $claimedUntil = $row === null ? null : DatabaseRow::nullableString($row, 'claimed_until');
        if ($row === null || DatabaseRow::string($row, 'state') !== NotificationIntentState::Processing->value
            || DatabaseRow::integer($row, 'revision') !== $expectedRevision
            || $claimedBy === null || $claimedBy === '' || $claimedUntil === null
            || CarbonImmutable::parse($claimedUntil)->greaterThan(CarbonImmutable::now())) {
            throw new InvalidArgumentException('Expired notification intent claim is unavailable or stale.');
        }

        return $this->transitionIntentLocked(
            $row, $expectedRevision, NotificationIntentState::Pending, $actor, $reason,
        );
    }

    private function transitionIntentLocked(
        object $row,
        int $expectedRevision,
        NotificationIntentState $next,
        CanonicalIdentifier $actor,
        string $reason,
    ): int {
        $current = NotificationIntentState::from(DatabaseRow::string($row, 'state'));
        if (! $current->allowsTransitionTo($next)) {
            throw new InvalidArgumentException('Notification intent transition is unavailable.');
        }
        $revision = $expectedRevision + 1;
        $rowId = DatabaseRow::string($row, 'id');
        $this->intentHistory($rowId, $revision, $current->value, $next->value,
            $actor, $reason, $this->intentSnapshot($row, $next->value, $revision));
        DB::table('communication_notification_intents')->where('id', $rowId)->update([
            'state' => $next->value, 'revision' => $revision,
            'claimed_by' => $next === NotificationIntentState::Processing ? DatabaseRow::nullableString($row, 'claimed_by') : null,
            'claimed_until' => $next === NotificationIntentState::Processing ? DatabaseRow::nullableString($row, 'claimed_until') : null,
            'actor_reference' => $actor->value, 'reason' => $reason, 'updated_at' => now(),
        ]);

        return $revision;
    }

    /** @return array<string,mixed> */
    private function rowSnapshot(object $row, string $state, int $revision): array
    {
        return ['id' => DatabaseRow::string($row, 'id'),
            'policy_version_id' => DatabaseRow::string($row, 'policy_version_id'),
            'idempotency_key' => DatabaseRow::string($row, 'idempotency_key'),
            'scheduled_for' => DatabaseRow::string($row, 'scheduled_for'),
            'valid_until' => DatabaseRow::nullableString($row, 'valid_until'),
            'state' => $state, 'revision' => $revision];
    }

    /** @return array<string,mixed> */
    private function occurrenceSnapshot(string $id, string $policyVersion, string $idempotencyKey,
        string $state, int $revision): array
    {
        return ['id' => $id, 'policy_version_id' => $policyVersion, 'idempotency_key' => $idempotencyKey,
            'state' => $state, 'revision' => $revision];
    }

    /** @return array<string,mixed> */
    private function intentSnapshot(object $row, string $state, int $revision): array
    {
        return ['id' => DatabaseRow::string($row, 'id'),
            'occurrence_id' => DatabaseRow::string($row, 'occurrence_id'),
            'policy_version_id' => DatabaseRow::string($row, 'policy_version_id'),
            'purpose' => DatabaseRow::string($row, 'purpose'),
            'idempotency_key' => DatabaseRow::string($row, 'idempotency_key'),
            'state' => $state, 'revision' => $revision];
    }

    /** @param array<string,mixed> $snapshot */
    private function occurrenceHistory(string $id, int $revision, ?string $from, string $to,
        CanonicalIdentifier $actor, string $reason, array $snapshot): void
    {
        DB::table('communication_notification_schedule_occurrence_history')->insert([
            'id' => CanonicalIdentifier::generate()->value, 'occurrence_id' => $id,
            'revision' => $revision, 'from_state' => $from, 'to_state' => $to,
            'actor_reference' => $actor->value, 'reason' => $reason,
            'snapshot' => $this->json($snapshot), 'recorded_at' => now(),
        ]);
    }

    /** @param array<string,mixed> $snapshot */
    private function intentHistory(string $id, int $revision, ?string $from, string $to,
        CanonicalIdentifier $actor, string $reason, array $snapshot): void
    {
        DB::table('communication_notification_intent_history')->insert([
            'id' => CanonicalIdentifier::generate()->value, 'intent_id' => $id,
            'revision' => $revision, 'from_state' => $from, 'to_state' => $to,
            'actor_reference' => $actor->value, 'reason' => $reason,
            'snapshot' => $this->json($snapshot), 'recorded_at' => now(),
        ]);
    }

    private function requireTransaction(): void
    {
        if (DB::transactionLevel() < 1) {
            throw new InvalidArgumentException('Notification timing work requires its owning transaction.');
        }
    }

    private function requireIdentifier(string $value, string $message): void
    {
        if (preg_match('/^[a-z][a-z0-9_.-]{0,99}$/D', $value) !== 1) {
            throw new InvalidArgumentException($message);
        }
    }

    private function requireIdempotencyKey(string $value): void
    {
        if (preg_match('/^[A-Za-z0-9][A-Za-z0-9_.:-]{0,199}$/D', $value) !== 1) {
            throw new InvalidArgumentException('Notification timing idempotency key is unavailable.');
        }
    }

    private function requireReason(string $reason): void
    {
        if ($reason === '' || trim($reason) !== $reason || mb_strlen($reason) > 500) {
            throw new InvalidArgumentException('Notification timing operation reason is invalid.');
        }
    }

    /** @param array<string,mixed> $value */
    private function json(array $value): string
    {
        try {
            return json_encode($value, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new InvalidArgumentException('Notification timing history is unavailable.', previous: $exception);
        }
    }
}

<?php

declare(strict_types=1);

namespace App\Application\Communication;

use App\Shared\Database\DatabaseRow;
use App\Shared\Identity\CanonicalIdentifier;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use JsonException;

/** Durable, provider-neutral Delivery/Attempt boundary; it has no dispatch capability. */
final class NotificationDeliveryLedger
{
    public function materializePending(
        CanonicalIdentifier $delivery,
        ?CanonicalIdentifier $occurrence,
        ?CanonicalIdentifier $policyVersion,
        string $recipientReference,
        string $purpose,
        string $channel,
        string $idempotencyKey,
        ?CarbonImmutable $validUntil,
        CanonicalIdentifier $actor,
        string $reason,
        ?CanonicalIdentifier $intent = null,
    ): void {
        $this->requireTransaction();
        $this->requireReference($recipientReference, 150, 'Notification delivery recipient is unavailable.');
        $this->requireIdentifier($purpose, 'Notification delivery purpose is unavailable.');
        $this->requireIdentifier($channel, 'Notification delivery channel is unavailable.');
        $this->requireIdempotencyKey($idempotencyKey);
        $this->requireReason($reason);
        $existing = DB::table('communication_notification_deliveries')
            ->where('idempotency_key', $idempotencyKey)->lockForUpdate()->first();
        if ($existing !== null) {
            $existingValidUntil = DatabaseRow::nullableString($existing, 'valid_until');
            if (DatabaseRow::string($existing, 'id') !== $delivery->value
                || DatabaseRow::string($existing, 'recipient_reference') !== $recipientReference
                || DatabaseRow::string($existing, 'purpose') !== $purpose
                || DatabaseRow::string($existing, 'channel') !== $channel
                || DatabaseRow::nullableString($existing, 'source_occurrence_id') !== $occurrence?->value
                || DatabaseRow::nullableString($existing, 'policy_version_id') !== $policyVersion?->value
                || DatabaseRow::nullableString($existing, 'source_intent_id') !== $intent?->value
                || ! (($existingValidUntil === null && $validUntil === null)
                    || ($existingValidUntil !== null && $validUntil !== null
                        && CarbonImmutable::parse($existingValidUntil)->equalTo($validUntil)))) {
                throw new InvalidArgumentException('Notification delivery idempotency binding conflicts.');
            }

            return;
        }
        $this->validateIntentBinding($intent, $occurrence, $policyVersion, $purpose);
        if (DB::table('communication_notification_deliveries')->where('id', $delivery->value)->exists()) {
            throw new InvalidArgumentException('Notification delivery identity already exists.');
        }
        $now = now();
        DB::table('communication_notification_deliveries')->insert([
            'id' => $delivery->value, 'source_occurrence_id' => $occurrence?->value,
            'policy_version_id' => $policyVersion?->value, 'source_intent_id' => $intent?->value,
            'recipient_reference' => $recipientReference,
            'purpose' => $purpose, 'channel' => $channel, 'state' => NotificationDeliveryState::Pending->value,
            'idempotency_key' => $idempotencyKey, 'revision' => 1, 'suppression_reason' => null,
            'claimed_by' => null, 'claimed_until' => null, 'actor_reference' => $actor->value,
            'reason' => $reason, 'valid_until' => $validUntil, 'created_at' => $now, 'updated_at' => $now,
        ]);
        $this->deliveryHistory($delivery->value, 1, null, NotificationDeliveryState::Pending->value,
            $actor, $reason, $this->deliverySnapshot($delivery->value, $occurrence?->value, $policyVersion?->value,
                $intent?->value, $recipientReference, $purpose, $channel,
                NotificationDeliveryState::Pending->value, 1));
    }

    /** Marks a pending delivery expired only after its immutable validity boundary has passed. */
    public function expirePendingIfDue(
        CanonicalIdentifier $delivery,
        int $expectedRevision,
        CarbonImmutable $now,
        CanonicalIdentifier $actor,
        string $reason,
    ): ?int {
        $this->requireTransaction();
        $this->requireReason($reason);
        $row = DB::table('communication_notification_deliveries')->where('id', $delivery->value)
            ->lockForUpdate()->first();
        if ($row === null || DatabaseRow::integer($row, 'revision') !== $expectedRevision) {
            throw new InvalidArgumentException('Notification delivery is unavailable or stale.');
        }
        $validUntil = DatabaseRow::nullableString($row, 'valid_until');
        if (DatabaseRow::string($row, 'state') !== NotificationDeliveryState::Pending->value || $validUntil === null
            || CarbonImmutable::parse($validUntil)->greaterThan($now->utc())) {
            return null;
        }

        return $this->transitionDeliveryLocked($row, NotificationDeliveryState::Expired, $actor, $reason);
    }

    public function claimPending(
        CanonicalIdentifier $delivery,
        CanonicalIdentifier $worker,
        CarbonImmutable $leaseUntil,
        string $reason,
    ): int {
        $this->requireTransaction();
        $this->requireReason($reason);
        if ($leaseUntil->lessThanOrEqualTo(CarbonImmutable::now())) {
            throw new InvalidArgumentException('Notification delivery claim lease is unavailable.');
        }
        $row = DB::table('communication_notification_deliveries')->where('id', $delivery->value)
            ->lockForUpdate()->first();
        $rowState = $row === null ? null : DatabaseRow::string($row, 'state');
        $rowRevision = $row === null ? null : DatabaseRow::integer($row, 'revision');
        $claimedBy = $row === null ? null : DatabaseRow::nullableString($row, 'claimed_by');
        $claimedUntil = $row === null ? null : DatabaseRow::nullableString($row, 'claimed_until');
        $validUntil = $row === null ? null : DatabaseRow::nullableString($row, 'valid_until');
        if ($row === null || $rowState !== NotificationDeliveryState::Pending->value
            || $claimedBy !== null || $claimedUntil !== null
            || ($validUntil !== null && CarbonImmutable::parse($validUntil)->lessThanOrEqualTo(CarbonImmutable::now()))) {
            throw new InvalidArgumentException('Pending notification delivery is unavailable.');
        }
        $this->validateCompletedIntentBinding($row);
        $revision = $rowRevision + 1;
        $rowId = DatabaseRow::string($row, 'id');
        $this->deliveryHistory($rowId, $revision, $rowState,
            NotificationDeliveryState::Processing->value, $worker, $reason,
            $this->rowSnapshot($row, NotificationDeliveryState::Processing->value, $revision));
        DB::table('communication_notification_deliveries')->where('id', $rowId)->update([
            'state' => NotificationDeliveryState::Processing->value, 'revision' => $revision,
            'claimed_by' => $worker->value, 'claimed_until' => $leaseUntil, 'actor_reference' => $worker->value,
            'reason' => $reason, 'updated_at' => now(),
        ]);

        return $revision;
    }

    public function transitionDelivery(
        CanonicalIdentifier $delivery,
        int $expectedRevision,
        NotificationDeliveryState $next,
        CanonicalIdentifier $actor,
        string $reason,
    ): int {
        $this->requireTransaction();
        $this->requireReason($reason);
        $row = DB::table('communication_notification_deliveries')->where('id', $delivery->value)
            ->lockForUpdate()->first();
        if ($row === null || DatabaseRow::integer($row, 'revision') !== $expectedRevision) {
            throw new InvalidArgumentException('Notification delivery is unavailable or stale.');
        }
        $rowValidUntil = DatabaseRow::nullableString($row, 'valid_until');
        if ($next === NotificationDeliveryState::Expired
            && ($rowValidUntil === null
                || CarbonImmutable::parse($rowValidUntil)->greaterThan(CarbonImmutable::now()))) {
            throw new InvalidArgumentException('Notification delivery has not reached its validity boundary.');
        }
        if ($next === NotificationDeliveryState::Pending
            && in_array(DatabaseRow::string($row, 'state'), [NotificationDeliveryState::Processing->value,
                NotificationDeliveryState::AwaitingEvidence->value], true)) {
            throw new InvalidArgumentException('Notification delivery retry requires a controlled definite-outcome path.');
        }
        if (in_array($next, [NotificationDeliveryState::Completed, NotificationDeliveryState::Failed], true)) {
            $this->requireTerminalDeliveryEvidence(DatabaseRow::string($row, 'id'), $next);
        }

        return $this->transitionDeliveryLocked($row, $next, $actor, $reason);
    }

    public function prepareAttempt(
        CanonicalIdentifier $delivery,
        int $expectedDeliveryRevision,
        CanonicalIdentifier $actor,
        string $reason,
        ?ProviderRouteSelectionCandidate $route = null,
    ): CanonicalIdentifier {
        $this->requireTransaction();
        $this->requireReason($reason);
        $row = DB::table('communication_notification_deliveries')->where('id', $delivery->value)
            ->lockForUpdate()->first();
        $rowState = $row === null ? null : DatabaseRow::string($row, 'state');
        $rowRevision = $row === null ? null : DatabaseRow::integer($row, 'revision');
        $claimedBy = $row === null ? null : DatabaseRow::nullableString($row, 'claimed_by');
        $claimedUntil = $row === null ? null : DatabaseRow::nullableString($row, 'claimed_until');
        $validUntil = $row === null ? null : DatabaseRow::nullableString($row, 'valid_until');
        if ($row === null || $rowState !== NotificationDeliveryState::Processing->value
            || $claimedBy === null || $claimedBy === '' || $claimedUntil === null
            || CarbonImmutable::parse($claimedUntil)->lessThanOrEqualTo(CarbonImmutable::now())
            || ($validUntil !== null && CarbonImmutable::parse($validUntil)->lessThanOrEqualTo(CarbonImmutable::now()))) {
            throw new InvalidArgumentException('Processing notification delivery is unavailable or stale.');
        }
        $this->validateRouteBinding(DatabaseRow::string($row, 'channel'), DatabaseRow::string($row, 'purpose'), $route);
        $latestSequence = DB::table('communication_notification_delivery_attempts')
            ->where('delivery_id', $delivery->value)->max('sequence');
        $sequence = ($latestSequence === null ? 0 : DatabaseRow::integerValue($latestSequence, 'attempt sequence')) + 1;
        $attempt = CanonicalIdentifier::generate();
        $idempotency = 'notification_delivery_'.$delivery->value.'_'.$sequence;
        $now = now();
        DB::table('communication_notification_delivery_attempts')->insert([
            'id' => $attempt->value, 'delivery_id' => $delivery->value, 'sequence' => $sequence,
            'state' => NotificationDeliveryAttemptState::Prepared->value, 'outcome' => null,
            'route_reference' => $route?->route->value, 'route_version' => $route?->routeVersion,
            'route_context_kind' => $route?->contextKind,
            'route_context_id' => $route?->contextId->value,
            'connection_reference' => $route?->connectionId?->value,
            'connection_version' => $route?->connectionVersion,
            'credential_reference' => $route?->credentialReference,
            'credential_generation' => $route?->credentialGeneration,
            'sender_identity_reference' => $route?->senderIdentityReference,
            'idempotency_key' => $idempotency, 'attempt_reference' => 'notification-attempt.'.$attempt->value,
            'revision' => 1, 'actor_reference' => $actor->value, 'reason' => $reason,
            'created_at' => $now, 'updated_at' => $now,
        ]);
        $this->attemptHistory($attempt->value, 1, null, NotificationDeliveryAttemptState::Prepared->value,
            $actor, $reason, ['id' => $attempt->value, 'delivery_id' => $delivery->value, 'sequence' => $sequence,
                'state' => NotificationDeliveryAttemptState::Prepared->value, 'revision' => 1]);

        return $attempt;
    }

    public function beginAttempt(
        CanonicalIdentifier $attempt,
        int $expectedRevision,
        CanonicalIdentifier $actor,
        string $reason,
    ): int {
        $this->requireTransaction();
        $this->requireReason($reason);
        $attemptReference = DB::table('communication_notification_delivery_attempts')->where('id', $attempt->value)
            ->first(['delivery_id']);
        if ($attemptReference === null) {
            throw new InvalidArgumentException('Prepared notification attempt is unavailable or stale.');
        }
        $attemptDeliveryId = DatabaseRow::string($attemptReference, 'delivery_id');
        // Keep delivery -> attempt lock order consistent with retry and terminal transitions.
        $delivery = DB::table('communication_notification_deliveries')->where('id', $attemptDeliveryId)
            ->lockForUpdate()->first();
        $deliveryState = $delivery === null ? null : DatabaseRow::string($delivery, 'state');
        $deliveryClaimedBy = $delivery === null ? null : DatabaseRow::nullableString($delivery, 'claimed_by');
        $deliveryClaimedUntil = $delivery === null ? null : DatabaseRow::nullableString($delivery, 'claimed_until');
        $deliveryValidUntil = $delivery === null ? null : DatabaseRow::nullableString($delivery, 'valid_until');
        if ($delivery === null || $deliveryState !== NotificationDeliveryState::Processing->value
            || $deliveryClaimedBy === null || $deliveryClaimedBy === '' || $deliveryClaimedUntil === null
            || CarbonImmutable::parse($deliveryClaimedUntil)->lessThanOrEqualTo(CarbonImmutable::now())
            || ($deliveryValidUntil !== null && CarbonImmutable::parse($deliveryValidUntil)->lessThanOrEqualTo(CarbonImmutable::now()))) {
            throw new InvalidArgumentException('Processing notification delivery is unavailable.');
        }
        $row = DB::table('communication_notification_delivery_attempts')->where('id', $attempt->value)
            ->lockForUpdate()->first();
        $rowDeliveryId = $row === null ? null : DatabaseRow::string($row, 'delivery_id');
        $rowState = $row === null ? null : DatabaseRow::string($row, 'state');
        $rowRevision = $row === null ? null : DatabaseRow::integer($row, 'revision');
        if ($row === null || $rowDeliveryId !== DatabaseRow::string($delivery, 'id')
            || $rowRevision !== $expectedRevision
            || $rowState !== NotificationDeliveryAttemptState::Prepared->value) {
            throw new InvalidArgumentException('Prepared notification attempt is unavailable or stale.');
        }
        $revision = $expectedRevision + 1;
        $rowId = DatabaseRow::string($row, 'id');
        $this->attemptHistory($rowId, $revision, $rowState,
            NotificationDeliveryAttemptState::Dispatching->value, $actor, $reason,
            ['id' => $rowId, 'delivery_id' => $rowDeliveryId, 'sequence' => DatabaseRow::integer($row, 'sequence'),
                'state' => NotificationDeliveryAttemptState::Dispatching->value, 'revision' => $revision]);
        DB::table('communication_notification_delivery_attempts')->where('id', $rowId)->update([
            'state' => NotificationDeliveryAttemptState::Dispatching->value, 'revision' => $revision,
            'actor_reference' => $actor->value, 'reason' => $reason, 'updated_at' => now(),
        ]);

        return $revision;
    }

    /**
     * Return the exact non-secret Attempt binding immediately before an
     * external provider boundary. The caller must keep the owning transaction
     * open; credentials and recipient addresses are intentionally excluded.
     *
     * @return array{attempt_reference:string,idempotency_key:string,delivery_id:string,channel:string,purpose:string,recipient_reference:string,route_reference:string,route_version:int,route_context_kind:string,route_context_id:string,connection_reference:string,connection_version:int,credential_reference:string,credential_generation:int,sender_identity_reference:string}
     */
    public function providerDispatchSnapshot(
        CanonicalIdentifier $attempt,
        int $expectedAttemptRevision,
        int $expectedDeliveryRevision,
        CanonicalIdentifier $worker,
    ): array {
        $this->requireTransaction();
        $attemptReference = DB::table('communication_notification_delivery_attempts')
            ->where('id', $attempt->value)->first(['delivery_id']);
        if ($attemptReference === null) {
            throw new InvalidArgumentException('Notification provider dispatch Attempt is unavailable.');
        }
        $attemptDeliveryId = DatabaseRow::string($attemptReference, 'delivery_id');
        $delivery = DB::table('communication_notification_deliveries')
            ->where('id', $attemptDeliveryId)->lockForUpdate()->first();
        $row = DB::table('communication_notification_delivery_attempts')
            ->where('id', $attempt->value)->lockForUpdate()->first();
        $deliveryId = $delivery === null ? null : DatabaseRow::string($delivery, 'id');
        $deliveryState = $delivery === null ? null : DatabaseRow::string($delivery, 'state');
        $deliveryRevision = $delivery === null ? null : DatabaseRow::integer($delivery, 'revision');
        $deliveryClaimedBy = $delivery === null ? null : DatabaseRow::nullableString($delivery, 'claimed_by');
        $deliveryClaimedUntil = $delivery === null ? null : DatabaseRow::nullableString($delivery, 'claimed_until');
        $deliveryValidUntil = $delivery === null ? null : DatabaseRow::nullableString($delivery, 'valid_until');
        $rowDeliveryId = $row === null ? null : DatabaseRow::string($row, 'delivery_id');
        $rowState = $row === null ? null : DatabaseRow::string($row, 'state');
        $rowRevision = $row === null ? null : DatabaseRow::integer($row, 'revision');
        if ($delivery === null || $row === null || $rowDeliveryId !== $deliveryId
            || $deliveryState !== NotificationDeliveryState::Processing->value
            || $deliveryRevision !== $expectedDeliveryRevision
            || $deliveryClaimedBy !== $worker->value || $deliveryClaimedUntil === null
            || CarbonImmutable::parse($deliveryClaimedUntil)->lessThanOrEqualTo(CarbonImmutable::now())
            || ($deliveryValidUntil !== null && CarbonImmutable::parse($deliveryValidUntil)->lessThanOrEqualTo(CarbonImmutable::now()))
            || $rowState !== NotificationDeliveryAttemptState::Dispatching->value
            || $rowRevision !== $expectedAttemptRevision) {
            throw new InvalidArgumentException('Notification provider dispatch binding is unavailable or stale.');
        }
        $attemptReferenceValue = DatabaseRow::string($row, 'attempt_reference');
        $idempotencyKey = DatabaseRow::string($row, 'idempotency_key');
        $channel = DatabaseRow::string($delivery, 'channel');
        $purpose = DatabaseRow::string($delivery, 'purpose');
        $recipientReference = DatabaseRow::string($delivery, 'recipient_reference');
        $routeReference = DatabaseRow::string($row, 'route_reference');
        $routeContextKind = DatabaseRow::string($row, 'route_context_kind');
        $routeContextId = DatabaseRow::string($row, 'route_context_id');
        $connectionReference = DatabaseRow::string($row, 'connection_reference');
        $credentialReference = DatabaseRow::string($row, 'credential_reference');
        $senderIdentityReference = DatabaseRow::string($row, 'sender_identity_reference');
        foreach ([
            $attemptReferenceValue, $idempotencyKey, $deliveryId, $channel, $purpose,
            $recipientReference, $routeReference, $routeContextKind,
            $routeContextId, $connectionReference, $credentialReference,
            $senderIdentityReference,
        ] as $value) {
            if (trim($value) === '') {
                throw new InvalidArgumentException('Notification provider dispatch binding is incomplete.');
            }
        }
        $routeVersion = DatabaseRow::integer($row, 'route_version');
        $connectionVersion = DatabaseRow::integer($row, 'connection_version');
        $credentialGeneration = DatabaseRow::integer($row, 'credential_generation');
        foreach ([$routeVersion, $connectionVersion, $credentialGeneration] as $value) {
            if ($value < 1) {
                throw new InvalidArgumentException('Notification provider dispatch binding is incomplete.');
            }
        }
        if (! in_array($routeContextKind, ['main', 'provider', 'customer'], true)) {
            throw new InvalidArgumentException('Notification provider dispatch context is unavailable.');
        }

        return [
            'attempt_reference' => $attemptReferenceValue,
            'idempotency_key' => $idempotencyKey,
            'delivery_id' => $deliveryId,
            'channel' => $channel,
            'purpose' => $purpose,
            'recipient_reference' => $recipientReference,
            'route_reference' => $routeReference,
            'route_version' => $routeVersion,
            'route_context_kind' => $routeContextKind,
            'route_context_id' => $routeContextId,
            'connection_reference' => $connectionReference,
            'connection_version' => $connectionVersion,
            'credential_reference' => $credentialReference,
            'credential_generation' => $credentialGeneration,
            'sender_identity_reference' => $senderIdentityReference,
        ];
    }

    /**
     * Return the exact non-secret binding for a pending provider evidence
     * inquiry. Only an AwaitingEvidence Attempt may be reconciled here.
     *
     * @return array{attempt_reference:string,attempt_revision:int,delivery_revision:int,recipient_reference:string,connection_reference:string,connection_version:int,credential_reference:string,credential_generation:int}
     */
    public function providerEvidenceSnapshot(CanonicalIdentifier $attempt): array
    {
        $this->requireTransaction();
        $attemptReference = DB::table('communication_notification_delivery_attempts')
            ->where('id', $attempt->value)->first(['delivery_id']);
        if ($attemptReference === null) {
            throw new InvalidArgumentException('Notification provider evidence Attempt is unavailable.');
        }
        $attemptDeliveryId = DatabaseRow::string($attemptReference, 'delivery_id');
        $delivery = DB::table('communication_notification_deliveries')
            ->where('id', $attemptDeliveryId)->lockForUpdate()->first();
        $row = DB::table('communication_notification_delivery_attempts')
            ->where('id', $attempt->value)->lockForUpdate()->first();
        $deliveryId = $delivery === null ? null : DatabaseRow::string($delivery, 'id');
        $rowDeliveryId = $row === null ? null : DatabaseRow::string($row, 'delivery_id');
        $deliveryChannel = $delivery === null ? null : DatabaseRow::string($delivery, 'channel');
        $deliveryState = $delivery === null ? null : DatabaseRow::string($delivery, 'state');
        $rowState = $row === null ? null : DatabaseRow::string($row, 'state');
        if ($delivery === null || $row === null || $rowDeliveryId !== $deliveryId
            || $deliveryChannel !== ProviderChannel::Email->value
            || $deliveryState !== NotificationDeliveryState::AwaitingEvidence->value
            || $rowState !== NotificationDeliveryAttemptState::AwaitingEvidence->value) {
            throw new InvalidArgumentException('Notification provider evidence Attempt is unavailable or stale.');
        }
        $attemptReferenceValue = DatabaseRow::string($row, 'attempt_reference');
        $recipientReference = DatabaseRow::string($delivery, 'recipient_reference');
        $connectionReference = DatabaseRow::string($row, 'connection_reference');
        $credentialReference = DatabaseRow::string($row, 'credential_reference');
        foreach ([$attemptReferenceValue, $recipientReference, $connectionReference,
            $credentialReference] as $value) {
            if (trim($value) === '') {
                throw new InvalidArgumentException('Notification provider evidence binding is incomplete.');
            }
        }
        $attemptRevision = DatabaseRow::integer($row, 'revision');
        $deliveryRevision = DatabaseRow::integer($delivery, 'revision');
        $connectionVersion = DatabaseRow::integer($row, 'connection_version');
        $credentialGeneration = DatabaseRow::integer($row, 'credential_generation');
        foreach ([$attemptRevision, $deliveryRevision, $connectionVersion,
            $credentialGeneration] as $value) {
            if ($value < 1) {
                throw new InvalidArgumentException('Notification provider evidence binding is incomplete.');
            }
        }

        return [
            'attempt_reference' => $attemptReferenceValue,
            'attempt_revision' => $attemptRevision,
            'delivery_revision' => $deliveryRevision,
            'recipient_reference' => $recipientReference,
            'connection_reference' => $connectionReference,
            'connection_version' => $connectionVersion,
            'credential_reference' => $credentialReference,
            'credential_generation' => $credentialGeneration,
        ];
    }

    public function transitionAttempt(
        CanonicalIdentifier $attempt,
        int $expectedRevision,
        NotificationDeliveryAttemptState $next,
        ?NotificationDeliveryAttemptOutcome $outcome,
        CanonicalIdentifier $actor,
        string $reason,
    ): int {
        $this->requireTransaction();
        $this->requireReason($reason);
        if ($next === NotificationDeliveryAttemptState::Closed && $outcome === null) {
            throw new InvalidArgumentException('Closed notification attempt requires an outcome.');
        }
        if ($next === NotificationDeliveryAttemptState::Closed
            && $outcome === NotificationDeliveryAttemptOutcome::AcceptedWithoutConfirmation) {
            throw new InvalidArgumentException('Provider acceptance without delivery confirmation requires awaiting evidence.');
        }
        $row = DB::table('communication_notification_delivery_attempts')->where('id', $attempt->value)
            ->lockForUpdate()->first();
        if ($row === null || DatabaseRow::integer($row, 'revision') !== $expectedRevision) {
            throw new InvalidArgumentException('Notification attempt is unavailable or stale.');
        }
        $current = NotificationDeliveryAttemptState::from(DatabaseRow::string($row, 'state'));
        if (! $current->allowsTransitionTo($next)) {
            throw new InvalidArgumentException('Notification attempt transition is unavailable.');
        }
        if ($next === NotificationDeliveryAttemptState::Closed) {
            if ($outcome === NotificationDeliveryAttemptOutcome::NotDispatched) {
                if ($current !== NotificationDeliveryAttemptState::Prepared) {
                    throw new InvalidArgumentException('Not-dispatched outcome requires a prepared attempt.');
                }
            } else {
                $this->requireUnambiguousTerminalEvidence(DatabaseRow::string($row, 'id'));
                $requiredEvidence = [
                    NotificationDeliveryAttemptOutcome::ConfirmedRejected->value => [
                        NotificationDeliveryEvidenceType::ProviderRejected,
                        NotificationDeliveryEvidenceType::SubmissionRejected,
                    ],
                    NotificationDeliveryAttemptOutcome::ConfirmedNonDelivery->value => NotificationDeliveryEvidenceType::ConfirmedNonDelivery,
                    NotificationDeliveryAttemptOutcome::ConfirmedDelivered->value => NotificationDeliveryEvidenceType::ConfirmedDelivered,
                    NotificationDeliveryAttemptOutcome::AcceptedWithoutConfirmation->value => NotificationDeliveryEvidenceType::ProviderAccepted,
                    NotificationDeliveryAttemptOutcome::InternallyPersisted->value => NotificationDeliveryEvidenceType::InternalPersistenceConfirmed,
                ][$outcome->value];
                if (! DB::table('communication_notification_delivery_evidence')
                    ->where('attempt_id', $attempt->value)
                    ->whereIn('evidence_type', array_map(
                        static fn (NotificationDeliveryEvidenceType $type): string => $type->value,
                        is_array($requiredEvidence) ? $requiredEvidence : [$requiredEvidence],
                    ))->exists()) {
                    throw new InvalidArgumentException('Closed notification attempt requires matching evidence.');
                }
            }
        }
        $revision = $expectedRevision + 1;
        $rowId = DatabaseRow::string($row, 'id');
        $rowDeliveryId = DatabaseRow::string($row, 'delivery_id');
        $snapshot = ['id' => $rowId, 'delivery_id' => $rowDeliveryId, 'sequence' => DatabaseRow::integer($row, 'sequence'),
            'state' => $next->value, 'outcome' => $outcome?->value, 'revision' => $revision];
        $this->attemptHistory($rowId, $revision, $current->value, $next->value, $actor, $reason, $snapshot);
        DB::table('communication_notification_delivery_attempts')->where('id', $rowId)->update([
            'state' => $next->value, 'outcome' => $outcome?->value, 'revision' => $revision,
            'actor_reference' => $actor->value, 'reason' => $reason, 'updated_at' => now(),
        ]);

        return $revision;
    }

    public function recordEvidence(
        CanonicalIdentifier $attempt,
        NotificationDeliveryEvidenceType $type,
        string $evidenceReference,
        ?string $providerReference,
        CarbonImmutable $observedAt,
        CanonicalIdentifier $actor,
        string $reason,
    ): void {
        $this->requireTransaction();
        $this->requireReference($evidenceReference, 200, 'Notification delivery evidence reference is unavailable.');
        if ($providerReference !== null) {
            $this->requireReference($providerReference, 180, 'Notification provider reference is unavailable.');
        }
        if (in_array($type, [
            NotificationDeliveryEvidenceType::ProviderAccepted,
            NotificationDeliveryEvidenceType::ProviderRejected,
            NotificationDeliveryEvidenceType::ConfirmedDelivered,
            NotificationDeliveryEvidenceType::ConfirmedNonDelivery,
        ], true) && $providerReference === null) {
            throw new InvalidArgumentException('External notification evidence requires a provider reference.');
        }
        if ($type === NotificationDeliveryEvidenceType::InternalPersistenceConfirmed && $providerReference !== null) {
            throw new InvalidArgumentException('Internal notification evidence cannot carry a provider reference.');
        }
        $this->requireReason($reason);
        // Keep delivery -> attempt lock order consistent with reconciliation,
        // terminal transitions and controlled recovery. Late evidence may be
        // appended after a terminal delivery, so the delivery is locked for
        // serialization but its lifecycle state is not restricted here.
        $attemptReference = DB::table('communication_notification_delivery_attempts')->where('id', $attempt->value)
            ->first(['delivery_id']);
        if ($attemptReference === null) {
            throw new InvalidArgumentException('Notification delivery attempt is unavailable.');
        }
        $attemptDeliveryId = DatabaseRow::string($attemptReference, 'delivery_id');
        $deliveryRow = DB::table('communication_notification_deliveries')->where('id', $attemptDeliveryId)
            ->lockForUpdate()->first();
        $attemptRow = DB::table('communication_notification_delivery_attempts')->where('id', $attempt->value)
            ->lockForUpdate()->first();
        if ($deliveryRow === null || $attemptRow === null
            || DatabaseRow::string($attemptRow, 'delivery_id') !== DatabaseRow::string($deliveryRow, 'id')) {
            throw new InvalidArgumentException('Notification delivery attempt is unavailable.');
        }
        $attemptState = NotificationDeliveryAttemptState::tryFrom(DatabaseRow::string($attemptRow, 'state'));
        if ($attemptState === null || ! in_array($attemptState, [
            NotificationDeliveryAttemptState::Dispatching,
            NotificationDeliveryAttemptState::AwaitingEvidence,
            NotificationDeliveryAttemptState::Closed,
        ], true) || ($attemptState === NotificationDeliveryAttemptState::Closed
            && DatabaseRow::nullableString($attemptRow, 'outcome') === NotificationDeliveryAttemptOutcome::NotDispatched->value)) {
            throw new InvalidArgumentException('Notification delivery evidence requires a dispatched attempt.');
        }
        if ($providerReference !== null) {
            $boundProviderReference = DB::table('communication_notification_delivery_evidence')
                ->where('attempt_id', $attempt->value)->whereNotNull('provider_reference')
                ->orderBy('recorded_at')->value('provider_reference');
            if ($boundProviderReference !== null && $boundProviderReference !== $providerReference) {
                throw new InvalidArgumentException('Notification provider evidence reference conflicts with the attempt binding.');
            }
        }
        $existing = DB::table('communication_notification_delivery_evidence')
            ->where('attempt_id', $attempt->value)->where('evidence_type', $type->value)
            ->where('evidence_reference', $evidenceReference)->lockForUpdate()->first();
        if ($existing !== null) {
            if (DatabaseRow::nullableString($existing, 'provider_reference') !== $providerReference
                || ! CarbonImmutable::parse(DatabaseRow::string($existing, 'observed_at'))->equalTo($observedAt)) {
                throw new InvalidArgumentException('Notification delivery evidence replay conflicts.');
            }

            return;
        }
        DB::table('communication_notification_delivery_evidence')->insert([
            'id' => CanonicalIdentifier::generate()->value, 'attempt_id' => $attempt->value,
            'evidence_type' => $type->value, 'evidence_reference' => $evidenceReference,
            'provider_reference' => $providerReference, 'observed_at' => $observedAt,
            'actor_reference' => $actor->value, 'reason' => $reason,
            'snapshot' => $this->json([
                'attempt_id' => $attempt->value, 'attempt_reference' => DatabaseRow::string($attemptRow, 'attempt_reference'),
                'evidence_type' => $type->value, 'evidence_reference' => $evidenceReference,
                'provider_reference' => $providerReference, 'observed_at' => $observedAt->toIso8601String(),
            ]),
            'recorded_at' => now(),
        ]);
    }

    /** Bind a bounded provider-email evidence result to its exact persisted Attempt without dispatch capability. */
    public function recordProviderEmailEvidence(
        ProviderEmailEvidenceResult $result,
        CarbonImmutable $observedAt,
        CanonicalIdentifier $actor,
        string $reason,
    ): CanonicalIdentifier {
        $this->requireTransaction();
        $attemptId = DB::table('communication_notification_delivery_attempts')
            ->where('attempt_reference', $result->attemptReference)->value('id');
        if (! is_string($attemptId)) {
            throw new InvalidArgumentException('Notification provider evidence attempt is unavailable.');
        }

        $type = match ($result->state) {
            ProviderEmailEvidenceState::ConfirmedDelivered => NotificationDeliveryEvidenceType::ConfirmedDelivered,
            ProviderEmailEvidenceState::ConfirmedNonDelivery => NotificationDeliveryEvidenceType::ConfirmedNonDelivery,
            ProviderEmailEvidenceState::OutcomeUnknown => NotificationDeliveryEvidenceType::OutcomeUnknown,
            ProviderEmailEvidenceState::ConflictingEvidence => NotificationDeliveryEvidenceType::Conflicting,
        };
        $evidenceReference = 'provider-email-evidence:'.substr(hash('sha256', $result->attemptReference), 0, 32)
            .':'.$result->state->value.':'.$observedAt->utc()->format('YmdHisu');
        $attempt = CanonicalIdentifier::fromString($attemptId);
        $this->recordEvidence($attempt, $type, $evidenceReference, $result->providerReference,
            $observedAt, $actor, $reason);

        return $attempt;
    }

    /**
     * Bind one adapter submission result to the exact Attempt and advance only
     * the provider-neutral lifecycle. This never claims delivery; accepted and
     * uncertain results remain awaiting later delivery evidence.
     */
    public function recordProviderEmailSubmission(
        string $attemptReference,
        ProviderEmailSubmissionResult $result,
        CarbonImmutable $observedAt,
        CanonicalIdentifier $actor,
        string $reason,
    ): CanonicalIdentifier {
        $this->requireTransaction();
        if (preg_match('/^[a-zA-Z0-9][a-zA-Z0-9_.:@-]{0,149}$/D', $attemptReference) !== 1) {
            throw new InvalidArgumentException('Notification provider submission attempt is unavailable.');
        }
        $attemptId = DB::table('communication_notification_delivery_attempts')
            ->where('attempt_reference', $attemptReference)->value('id');
        if (! is_string($attemptId)) {
            throw new InvalidArgumentException('Notification provider submission attempt is unavailable.');
        }

        $type = match ($result->state) {
            ProviderEmailSubmissionState::AcceptedWithoutDeliveryConfirmation => NotificationDeliveryEvidenceType::DispatchSubmitted,
            ProviderEmailSubmissionState::Rejected => NotificationDeliveryEvidenceType::SubmissionRejected,
            ProviderEmailSubmissionState::OutcomeUnknown => NotificationDeliveryEvidenceType::OutcomeUnknown,
        };
        $status = $result->transportStatus === null ? 'none' : (string) $result->transportStatus;
        $evidenceReference = 'provider-email-submission:'.substr(hash('sha256', $attemptReference), 0, 32)
            .':'.$result->state->value.':'.$status;
        $attempt = CanonicalIdentifier::fromString($attemptId);
        $existing = DB::table('communication_notification_delivery_evidence')
            ->where('attempt_id', $attemptId)
            ->whereIn('evidence_type', [
                NotificationDeliveryEvidenceType::DispatchSubmitted->value,
                NotificationDeliveryEvidenceType::SubmissionRejected->value,
                NotificationDeliveryEvidenceType::OutcomeUnknown->value,
            ])->lockForUpdate()->first();
        if ($existing !== null && DatabaseRow::string($existing, 'evidence_type') !== $type->value) {
            throw new InvalidArgumentException('Notification provider submission result conflicts with the Attempt.');
        }
        $this->recordEvidence($attempt, $type, $evidenceReference, null, $observedAt, $actor, $reason);

        $row = DB::table('communication_notification_delivery_attempts')->where('id', $attemptId)
            ->lockForUpdate()->first(['delivery_id', 'revision', 'state']);
        if ($row === null) {
            throw new InvalidArgumentException('Notification provider submission Attempt is unavailable.');
        }
        if (DatabaseRow::string($row, 'state') !== NotificationDeliveryAttemptState::Dispatching->value) {
            return $attempt;
        }

        if ($result->state === ProviderEmailSubmissionState::Rejected) {
            $this->transitionAttempt($attempt, DatabaseRow::integer($row, 'revision'),
                NotificationDeliveryAttemptState::Closed, NotificationDeliveryAttemptOutcome::ConfirmedRejected,
                $actor, 'provider submission rejected');
            $rowDeliveryId = DatabaseRow::string($row, 'delivery_id');
            $delivery = DB::table('communication_notification_deliveries')->where('id', $rowDeliveryId)
                ->lockForUpdate()->first(['revision']);
            if ($delivery === null) {
                throw new InvalidArgumentException('Notification provider submission delivery is unavailable.');
            }
            $this->transitionDelivery(CanonicalIdentifier::fromString($rowDeliveryId), DatabaseRow::integer($delivery, 'revision'),
                NotificationDeliveryState::Failed, $actor, 'provider submission rejected');

            return $attempt;
        }

        $outcome = $result->state === ProviderEmailSubmissionState::AcceptedWithoutDeliveryConfirmation
            ? NotificationDeliveryAttemptOutcome::AcceptedWithoutConfirmation : null;
        $reason = $result->state === ProviderEmailSubmissionState::OutcomeUnknown
            ? 'provider submission outcome unknown' : 'provider submission accepted';
        $rowDeliveryId = DatabaseRow::string($row, 'delivery_id');
        $this->transitionAttempt($attempt, DatabaseRow::integer($row, 'revision'),
            NotificationDeliveryAttemptState::AwaitingEvidence, $outcome, $actor, $reason);
        $delivery = DB::table('communication_notification_deliveries')->where('id', $rowDeliveryId)
            ->lockForUpdate()->first(['revision']);
        if ($delivery === null) {
            throw new InvalidArgumentException('Notification provider submission delivery is unavailable.');
        }
        $this->transitionDelivery(CanonicalIdentifier::fromString($rowDeliveryId), DatabaseRow::integer($delivery, 'revision'),
            NotificationDeliveryState::AwaitingEvidence, $actor, $reason);

        return $attempt;
    }

    /** @return array{attempt_revision:int,delivery_revision:int} */
    public function reconcileAttemptEvidence(
        CanonicalIdentifier $attempt,
        int $expectedAttemptRevision,
        int $expectedDeliveryRevision,
        CanonicalIdentifier $actor,
        string $reason,
    ): array {
        $this->requireTransaction();
        $this->requireReason($reason);
        $attemptReference = DB::table('communication_notification_delivery_attempts')->where('id', $attempt->value)
            ->first(['delivery_id']);
        if ($attemptReference === null) {
            throw new InvalidArgumentException('Notification attempt is unavailable or stale for reconciliation.');
        }
        $attemptDeliveryId = DatabaseRow::string($attemptReference, 'delivery_id');
        // Keep delivery -> attempt lock order consistent with terminal transitions and retries.
        $deliveryRow = DB::table('communication_notification_deliveries')->where('id', $attemptDeliveryId)
            ->lockForUpdate()->first();
        $attemptRow = DB::table('communication_notification_delivery_attempts')->where('id', $attempt->value)
            ->lockForUpdate()->first();
        if ($attemptRow === null || $deliveryRow === null
            || DatabaseRow::string($attemptRow, 'delivery_id') !== DatabaseRow::string($deliveryRow, 'id')
            || DatabaseRow::integer($attemptRow, 'revision') !== $expectedAttemptRevision
            || ! in_array(DatabaseRow::string($attemptRow, 'state'), [NotificationDeliveryAttemptState::Dispatching->value,
                NotificationDeliveryAttemptState::AwaitingEvidence->value], true)) {
            throw new InvalidArgumentException('Notification attempt is unavailable or stale for reconciliation.');
        }
        if (DatabaseRow::integer($deliveryRow, 'revision') !== $expectedDeliveryRevision
            || ! in_array(DatabaseRow::string($deliveryRow, 'state'), [NotificationDeliveryState::Processing->value,
                NotificationDeliveryState::AwaitingEvidence->value], true)) {
            throw new InvalidArgumentException('Notification delivery is unavailable or stale for reconciliation.');
        }
        $evidence = DB::table('communication_notification_delivery_evidence')
            ->where('attempt_id', $attempt->value)->orderByDesc('recorded_at')->lockForUpdate()->get();
        $types = [];
        foreach ($evidence as $evidenceRow) {
            $types[] = DatabaseRow::string($evidenceRow, 'evidence_type');
        }
        $terminalTypes = array_values(array_unique(array_intersect($types, [
            NotificationDeliveryEvidenceType::ProviderRejected->value,
            NotificationDeliveryEvidenceType::SubmissionRejected->value,
            NotificationDeliveryEvidenceType::ConfirmedDelivered->value,
            NotificationDeliveryEvidenceType::ConfirmedNonDelivery->value,
            NotificationDeliveryEvidenceType::InternalPersistenceConfirmed->value,
        ])));
        if (count($terminalTypes) > 1) {
            throw new InvalidArgumentException('Conflicting notification delivery evidence requires reconciliation.');
        }
        $outcome = match (true) {
            in_array(NotificationDeliveryEvidenceType::ConfirmedDelivered->value, $types, true) => [NotificationDeliveryAttemptOutcome::ConfirmedDelivered, NotificationDeliveryState::Completed],
            in_array(NotificationDeliveryEvidenceType::InternalPersistenceConfirmed->value, $types, true) => [NotificationDeliveryAttemptOutcome::InternallyPersisted, NotificationDeliveryState::Completed],
            in_array(NotificationDeliveryEvidenceType::ConfirmedNonDelivery->value, $types, true) => [NotificationDeliveryAttemptOutcome::ConfirmedNonDelivery, NotificationDeliveryState::Failed],
            in_array(NotificationDeliveryEvidenceType::ProviderRejected->value, $types, true)
                || in_array(NotificationDeliveryEvidenceType::SubmissionRejected->value, $types, true) => [NotificationDeliveryAttemptOutcome::ConfirmedRejected, NotificationDeliveryState::Failed],
            default => null,
        };
        if ($outcome === null) {
            throw new InvalidArgumentException('Notification delivery evidence does not establish a terminal outcome.');
        }
        $attemptRevision = $this->transitionAttempt($attempt, $expectedAttemptRevision,
            NotificationDeliveryAttemptState::Closed, $outcome[0], $actor, $reason);
        $deliveryRevision = $this->transitionDelivery(CanonicalIdentifier::fromString(DatabaseRow::string($attemptRow, 'delivery_id')),
            $expectedDeliveryRevision, $outcome[1], $actor, $reason);

        return ['attempt_revision' => $attemptRevision, 'delivery_revision' => $deliveryRevision];
    }

    public function requeueAfterDefiniteOutcome(
        CanonicalIdentifier $delivery,
        int $expectedRevision,
        CanonicalIdentifier $actor,
        string $reason,
    ): int {
        $this->requireTransaction();
        $this->requireReason($reason);
        $row = DB::table('communication_notification_deliveries')->where('id', $delivery->value)
            ->lockForUpdate()->first();
        if ($row === null || DatabaseRow::integer($row, 'revision') !== $expectedRevision
            || ! in_array(DatabaseRow::string($row, 'state'), [NotificationDeliveryState::Processing->value,
                NotificationDeliveryState::AwaitingEvidence->value], true)) {
            throw new InvalidArgumentException('Notification delivery is unavailable or stale for controlled retry.');
        }
        $attempt = DB::table('communication_notification_delivery_attempts')
            ->where('delivery_id', $delivery->value)->orderByDesc('sequence')->lockForUpdate()->first();
        if ($attempt === null || DatabaseRow::string($attempt, 'state') !== NotificationDeliveryAttemptState::Closed->value) {
            throw new InvalidArgumentException('Notification delivery has no closed attempt for controlled retry.');
        }
        $outcome = NotificationDeliveryAttemptOutcome::tryFrom(DatabaseRow::string($attempt, 'outcome'));
        if ($outcome === null || ! in_array($outcome, [NotificationDeliveryAttemptOutcome::NotDispatched,
            NotificationDeliveryAttemptOutcome::ConfirmedRejected,
            NotificationDeliveryAttemptOutcome::ConfirmedNonDelivery], true)) {
            throw new InvalidArgumentException('Notification delivery outcome is uncertain; blind retry is prohibited.');
        }
        if ($outcome === NotificationDeliveryAttemptOutcome::NotDispatched
            && DB::table('communication_notification_delivery_attempt_history')->where('attempt_id', DatabaseRow::string($attempt, 'id'))
                ->where('to_state', NotificationDeliveryAttemptState::Dispatching->value)->exists()) {
            throw new InvalidArgumentException('Notification delivery dispatch outcome is uncertain; retry is prohibited.');
        }
        $evidence = DB::table('communication_notification_delivery_evidence')
            ->where('attempt_id', DatabaseRow::string($attempt, 'id'))->get(['evidence_type']);
        if ($outcome === NotificationDeliveryAttemptOutcome::NotDispatched && $evidence->isNotEmpty()) {
            throw new InvalidArgumentException('Notification delivery has dispatch evidence; retry is prohibited.');
        }
        if ($evidence->contains(static fn (object $row): bool => in_array(DatabaseRow::string($row, 'evidence_type'), [
            NotificationDeliveryEvidenceType::OutcomeUnknown->value,
            NotificationDeliveryEvidenceType::Conflicting->value,
        ], true))) {
            throw new InvalidArgumentException('Notification delivery evidence remains uncertain; retry is prohibited.');
        }
        if ($outcome === NotificationDeliveryAttemptOutcome::ConfirmedRejected
            && ! DB::table('communication_notification_delivery_evidence')->where('attempt_id', DatabaseRow::string($attempt, 'id'))
                ->whereIn('evidence_type', [NotificationDeliveryEvidenceType::ProviderRejected->value,
                    NotificationDeliveryEvidenceType::SubmissionRejected->value])->exists()) {
            throw new InvalidArgumentException('Provider rejection evidence is unavailable for controlled retry.');
        }
        if ($outcome === NotificationDeliveryAttemptOutcome::ConfirmedNonDelivery
            && ! DB::table('communication_notification_delivery_evidence')->where('attempt_id', DatabaseRow::string($attempt, 'id'))
                ->where('evidence_type', NotificationDeliveryEvidenceType::ConfirmedNonDelivery->value)->exists()) {
            throw new InvalidArgumentException('Non-delivery evidence is unavailable for controlled retry.');
        }
        $terminalEvidenceTypes = DB::table('communication_notification_delivery_evidence')
            ->where('attempt_id', DatabaseRow::string($attempt, 'id'))
            ->whereIn('evidence_type', [
                NotificationDeliveryEvidenceType::ProviderRejected->value,
                NotificationDeliveryEvidenceType::SubmissionRejected->value,
                NotificationDeliveryEvidenceType::ConfirmedDelivered->value,
                NotificationDeliveryEvidenceType::ConfirmedNonDelivery->value,
                NotificationDeliveryEvidenceType::InternalPersistenceConfirmed->value,
            ])
            ->distinct()->pluck('evidence_type')->all();
        if (count($terminalEvidenceTypes) > 1) {
            throw new InvalidArgumentException('Conflicting notification delivery evidence requires reconciliation.');
        }

        $validUntil = DatabaseRow::nullableString($row, 'valid_until');
        $next = $validUntil !== null
            && CarbonImmutable::parse($validUntil)->lessThanOrEqualTo(CarbonImmutable::now())
            ? NotificationDeliveryState::Expired
            : NotificationDeliveryState::Pending;

        return $this->transitionDeliveryLocked($row, $next, $actor, $reason);
    }

    public function releaseExpiredClaim(
        CanonicalIdentifier $delivery,
        int $expectedRevision,
        CanonicalIdentifier $worker,
        string $reason,
    ): int {
        $this->requireTransaction();
        $this->requireReason($reason);
        $row = DB::table('communication_notification_deliveries')->where('id', $delivery->value)
            ->lockForUpdate()->first();
        $claimedBy = $row === null ? null : DatabaseRow::nullableString($row, 'claimed_by');
        $claimedUntil = $row === null ? null : DatabaseRow::nullableString($row, 'claimed_until');
        if ($row === null || DatabaseRow::string($row, 'state') !== NotificationDeliveryState::Processing->value
            || DatabaseRow::integer($row, 'revision') !== $expectedRevision
            || $claimedBy !== $worker->value || $claimedUntil === null
            || CarbonImmutable::parse($claimedUntil)->greaterThan(CarbonImmutable::now())) {
            throw new InvalidArgumentException('Expired notification delivery claim is unavailable or stale.');
        }
        $attempts = DB::table('communication_notification_delivery_attempts')
            ->where('delivery_id', $delivery->value)->orderByDesc('sequence')->lockForUpdate()->get();
        foreach ($attempts as $attempt) {
            if (in_array(DatabaseRow::string($attempt, 'state'), [NotificationDeliveryAttemptState::Dispatching->value,
                NotificationDeliveryAttemptState::AwaitingEvidence->value], true)) {
                throw new InvalidArgumentException('Expired claim has an uncertain attempt; blind recovery is prohibited.');
            }
        }
        $latest = $attempts->first();
        if ($latest !== null && DatabaseRow::string($latest, 'state') === NotificationDeliveryAttemptState::Prepared->value) {
            $this->transitionAttempt(CanonicalIdentifier::fromString(DatabaseRow::string($latest, 'id')),
                DatabaseRow::integer($latest, 'revision'),
                NotificationDeliveryAttemptState::Cancelled, null, $worker, $reason);
        } elseif ($latest !== null && DatabaseRow::string($latest, 'state') !== NotificationDeliveryAttemptState::Cancelled->value) {
            throw new InvalidArgumentException('Expired claim requires explicit outcome reconciliation.');
        }

        $validUntil = DatabaseRow::nullableString($row, 'valid_until');
        $next = $validUntil !== null
            && CarbonImmutable::parse($validUntil)->lessThanOrEqualTo(CarbonImmutable::now())
            ? NotificationDeliveryState::Expired
            : NotificationDeliveryState::Pending;

        return $this->transitionDeliveryLocked($row, $next, $worker, $reason);
    }

    private function transitionDeliveryLocked(object $row, NotificationDeliveryState $next,
        CanonicalIdentifier $actor, string $reason): int
    {
        $current = NotificationDeliveryState::from(DatabaseRow::string($row, 'state'));
        $rowRevision = DatabaseRow::integer($row, 'revision');
        if (! $current->allowsTransitionTo($next)) {
            throw new InvalidArgumentException('Notification delivery transition is unavailable.');
        }
        $rowId = DatabaseRow::string($row, 'id');
        $this->deliveryHistory($rowId, $rowRevision + 1, $current->value, $next->value, $actor, $reason,
            $this->rowSnapshot($row, $next->value, $rowRevision + 1));
        DB::table('communication_notification_deliveries')->where('id', $rowId)->update([
            'state' => $next->value, 'revision' => $rowRevision + 1,
            'claimed_by' => $next === NotificationDeliveryState::Processing ? DatabaseRow::nullableString($row, 'claimed_by') : null,
            'claimed_until' => $next === NotificationDeliveryState::Processing ? DatabaseRow::nullableString($row, 'claimed_until') : null,
            'actor_reference' => $actor->value, 'reason' => $reason, 'updated_at' => now(),
        ]);

        return $rowRevision + 1;
    }

    private function validateRouteBinding(string $channel, string $purpose, ?ProviderRouteSelectionCandidate $route): void
    {
        if ($route === null) {
            return;
        }
        if ($route->channel->value !== $channel || $route->purpose !== $purpose
            || $route->routeVersion === null || $route->connectionId === null
            || $route->connectionVersion === null || $route->credentialGeneration === null
            || $route->credentialReference === null
            || $route->senderIdentityReference === null) {
            throw new InvalidArgumentException('Notification attempt route binding is unavailable.');
        }
    }

    /** @return array<string,mixed> */
    private function rowSnapshot(object $row, string $state, int $revision): array
    {
        return ['id' => DatabaseRow::string($row, 'id'),
            'source_occurrence_id' => DatabaseRow::nullableString($row, 'source_occurrence_id'),
            'policy_version_id' => DatabaseRow::nullableString($row, 'policy_version_id'),
            'source_intent_id' => DatabaseRow::nullableString($row, 'source_intent_id'),
            'recipient_reference' => DatabaseRow::string($row, 'recipient_reference'),
            'purpose' => DatabaseRow::string($row, 'purpose'), 'channel' => DatabaseRow::string($row, 'channel'),
            'state' => $state, 'idempotency_key' => DatabaseRow::string($row, 'idempotency_key'),
            'revision' => $revision];
    }

    /** @return array<string,mixed> */
    private function deliverySnapshot(string $id, ?string $occurrence, ?string $policyVersion, ?string $intent,
        string $recipient, string $purpose, string $channel, string $state, int $revision): array
    {
        return ['id' => $id, 'source_occurrence_id' => $occurrence, 'policy_version_id' => $policyVersion,
            'source_intent_id' => $intent, 'recipient_reference' => $recipient, 'purpose' => $purpose,
            'channel' => $channel,
            'state' => $state, 'revision' => $revision];
    }

    private function validateIntentBinding(?CanonicalIdentifier $intent, ?CanonicalIdentifier $occurrence,
        ?CanonicalIdentifier $policyVersion, string $purpose): void
    {
        if ($intent === null) {
            return;
        }
        if ($occurrence === null || $policyVersion === null) {
            throw new InvalidArgumentException('Notification delivery intent binding is incomplete.');
        }
        $row = DB::table('communication_notification_intents')->where('id', $intent->value)
            ->lockForUpdate()->first();
        if ($row === null || DatabaseRow::string($row, 'state') !== NotificationIntentState::Processing->value
            || DatabaseRow::string($row, 'occurrence_id') !== $occurrence->value
            || DatabaseRow::string($row, 'policy_version_id') !== $policyVersion->value
            || DatabaseRow::string($row, 'purpose') !== $purpose) {
            throw new InvalidArgumentException('Processing notification intent binding is unavailable.');
        }
    }

    private function validateCompletedIntentBinding(object $delivery): void
    {
        $sourceIntentId = DatabaseRow::nullableString($delivery, 'source_intent_id');
        if ($sourceIntentId === null) {
            return;
        }
        $intent = DB::table('communication_notification_intents')->where('id', $sourceIntentId)
            ->lockForUpdate()->first();
        if ($intent === null || DatabaseRow::string($intent, 'state') !== NotificationIntentState::Completed->value
            || DatabaseRow::string($intent, 'occurrence_id') !== DatabaseRow::string($delivery, 'source_occurrence_id')
            || DatabaseRow::string($intent, 'policy_version_id') !== DatabaseRow::string($delivery, 'policy_version_id')
            || DatabaseRow::string($intent, 'purpose') !== DatabaseRow::string($delivery, 'purpose')) {
            throw new InvalidArgumentException('Completed notification intent binding is unavailable.');
        }
    }

    private function requireTerminalDeliveryEvidence(string $deliveryId, NotificationDeliveryState $next): void
    {
        $attempt = DB::table('communication_notification_delivery_attempts')
            ->where('delivery_id', $deliveryId)->orderByDesc('sequence')->lockForUpdate()->first();
        if ($attempt === null || DatabaseRow::string($attempt, 'state') !== NotificationDeliveryAttemptState::Closed->value) {
            throw new InvalidArgumentException('Terminal notification delivery state requires a closed attempt.');
        }
        $outcome = NotificationDeliveryAttemptOutcome::tryFrom(DatabaseRow::string($attempt, 'outcome'));
        $required = match ($next) {
            NotificationDeliveryState::Completed => match ($outcome) {
                NotificationDeliveryAttemptOutcome::ConfirmedDelivered => NotificationDeliveryEvidenceType::ConfirmedDelivered,
                NotificationDeliveryAttemptOutcome::InternallyPersisted => NotificationDeliveryEvidenceType::InternalPersistenceConfirmed,
                default => null,
            },
            NotificationDeliveryState::Failed => match ($outcome) {
                NotificationDeliveryAttemptOutcome::ConfirmedRejected => [NotificationDeliveryEvidenceType::ProviderRejected,
                    NotificationDeliveryEvidenceType::SubmissionRejected],
                NotificationDeliveryAttemptOutcome::ConfirmedNonDelivery => NotificationDeliveryEvidenceType::ConfirmedNonDelivery,
                default => null,
            },
            default => null,
        };
        if ($required === null || ! DB::table('communication_notification_delivery_evidence')
            ->where('attempt_id', DatabaseRow::string($attempt, 'id'))
            ->whereIn('evidence_type', array_map(
                static fn (NotificationDeliveryEvidenceType $type): string => $type->value,
                is_array($required) ? $required : [$required],
            ))->exists()) {
            throw new InvalidArgumentException('Terminal notification delivery state requires matching evidence.');
        }
    }

    private function requireUnambiguousTerminalEvidence(string $attemptId): void
    {
        $terminalTypes = DB::table('communication_notification_delivery_evidence')
            ->where('attempt_id', $attemptId)
            ->whereIn('evidence_type', [
                NotificationDeliveryEvidenceType::ProviderRejected->value,
                NotificationDeliveryEvidenceType::SubmissionRejected->value,
                NotificationDeliveryEvidenceType::ConfirmedDelivered->value,
                NotificationDeliveryEvidenceType::ConfirmedNonDelivery->value,
                NotificationDeliveryEvidenceType::InternalPersistenceConfirmed->value,
            ])->distinct()->pluck('evidence_type')->all();
        if (count($terminalTypes) > 1
            || DB::table('communication_notification_delivery_evidence')->where('attempt_id', $attemptId)
                ->where('evidence_type', NotificationDeliveryEvidenceType::Conflicting->value)->exists()) {
            throw new InvalidArgumentException('Conflicting notification delivery evidence requires reconciliation.');
        }
    }

    /** @param array<string,mixed> $snapshot */
    private function deliveryHistory(string $id, int $revision, ?string $from, string $to,
        CanonicalIdentifier $actor, string $reason, array $snapshot): void
    {
        DB::table('communication_notification_delivery_history')->insert([
            'id' => CanonicalIdentifier::generate()->value, 'delivery_id' => $id, 'revision' => $revision,
            'from_state' => $from, 'to_state' => $to, 'actor_reference' => $actor->value,
            'reason' => $reason, 'snapshot' => $this->json($snapshot), 'recorded_at' => now(),
        ]);
    }

    /** @param array<string,mixed> $snapshot */
    private function attemptHistory(string $id, int $revision, ?string $from, string $to,
        CanonicalIdentifier $actor, string $reason, array $snapshot): void
    {
        DB::table('communication_notification_delivery_attempt_history')->insert([
            'id' => CanonicalIdentifier::generate()->value, 'attempt_id' => $id, 'revision' => $revision,
            'from_state' => $from, 'to_state' => $to, 'actor_reference' => $actor->value,
            'reason' => $reason, 'snapshot' => $this->json($snapshot), 'recorded_at' => now(),
        ]);
    }

    private function requireTransaction(): void
    {
        if (DB::transactionLevel() < 1) {
            throw new InvalidArgumentException('Notification delivery work requires its owning transaction.');
        }
    }

    private function requireIdentifier(string $value, string $message): void
    {
        if (preg_match('/^[a-z][a-z0-9_.-]{0,99}$/D', $value) !== 1) {
            throw new InvalidArgumentException($message);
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
            throw new InvalidArgumentException('Notification delivery idempotency key is unavailable.');
        }
    }

    private function requireReason(string $reason): void
    {
        if ($reason === '' || trim($reason) !== $reason || mb_strlen($reason) > 500) {
            throw new InvalidArgumentException('Notification delivery operation reason is invalid.');
        }
    }

    /** @param array<string,mixed> $value */
    private function json(array $value): string
    {
        try {
            return json_encode($value, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new InvalidArgumentException('Notification delivery history is unavailable.', previous: $exception);
        }
    }
}

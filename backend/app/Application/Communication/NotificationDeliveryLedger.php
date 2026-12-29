<?php

declare(strict_types=1);

namespace App\Application\Communication;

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
            if ($existing->id !== $delivery->value || $existing->recipient_reference !== $recipientReference
                || $existing->purpose !== $purpose || $existing->channel !== $channel
                || $existing->source_occurrence_id !== $occurrence?->value
                || $existing->policy_version_id !== $policyVersion?->value
                || $existing->source_intent_id !== $intent?->value
                || ! (($existing->valid_until === null && $validUntil === null)
                    || ($existing->valid_until !== null && $validUntil !== null
                        && CarbonImmutable::parse((string) $existing->valid_until)->equalTo($validUntil)))) {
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
        if ($row === null || ! is_numeric($row->revision ?? null) || (int) $row->revision !== $expectedRevision) {
            throw new InvalidArgumentException('Notification delivery is unavailable or stale.');
        }
        if ($row->state !== NotificationDeliveryState::Pending->value || $row->valid_until === null
            || CarbonImmutable::parse((string) $row->valid_until)->greaterThan($now->utc())) {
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
        if ($row === null || $row->state !== NotificationDeliveryState::Pending->value
            || ! is_numeric($row->revision ?? null)
            || ($row->claimed_by ?? null) !== null || ($row->claimed_until ?? null) !== null
            || ($row->valid_until !== null
                && CarbonImmutable::parse((string) $row->valid_until)->lessThanOrEqualTo(CarbonImmutable::now()))) {
            throw new InvalidArgumentException('Pending notification delivery is unavailable.');
        }
        $this->validateCompletedIntentBinding($row);
        $revision = (int) $row->revision + 1;
        $this->deliveryHistory((string) $row->id, $revision, (string) $row->state,
            NotificationDeliveryState::Processing->value, $worker, $reason,
            $this->rowSnapshot($row, NotificationDeliveryState::Processing->value, $revision));
        DB::table('communication_notification_deliveries')->where('id', $row->id)->update([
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
        if ($row === null || ! is_numeric($row->revision ?? null) || (int) $row->revision !== $expectedRevision) {
            throw new InvalidArgumentException('Notification delivery is unavailable or stale.');
        }
        if ($next === NotificationDeliveryState::Expired
            && ($row->valid_until === null
                || CarbonImmutable::parse((string) $row->valid_until)->greaterThan(CarbonImmutable::now()))) {
            throw new InvalidArgumentException('Notification delivery has not reached its validity boundary.');
        }
        if ($next === NotificationDeliveryState::Pending
            && in_array($row->state, [NotificationDeliveryState::Processing->value,
                NotificationDeliveryState::AwaitingEvidence->value], true)) {
            throw new InvalidArgumentException('Notification delivery retry requires a controlled definite-outcome path.');
        }
        if (in_array($next, [NotificationDeliveryState::Completed, NotificationDeliveryState::Failed], true)) {
            $this->requireTerminalDeliveryEvidence((string) $row->id, $next);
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
        if ($row === null || $row->state !== NotificationDeliveryState::Processing->value
            || ! is_numeric($row->revision ?? null) || (int) $row->revision !== $expectedDeliveryRevision
            || ! is_string($row->claimed_by ?? null) || $row->claimed_by === '' || $row->claimed_until === null
            || CarbonImmutable::parse((string) $row->claimed_until)->lessThanOrEqualTo(CarbonImmutable::now())
            || ($row->valid_until !== null
                && CarbonImmutable::parse((string) $row->valid_until)->lessThanOrEqualTo(CarbonImmutable::now()))) {
            throw new InvalidArgumentException('Processing notification delivery is unavailable or stale.');
        }
        $this->validateRouteBinding($row, $route);
        $sequence = (int) DB::table('communication_notification_delivery_attempts')
            ->where('delivery_id', $delivery->value)->max('sequence') + 1;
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
        // Keep delivery -> attempt lock order consistent with retry and terminal transitions.
        $delivery = DB::table('communication_notification_deliveries')->where('id', $attemptReference->delivery_id)
            ->lockForUpdate()->first();
        if ($delivery === null || $delivery->state !== NotificationDeliveryState::Processing->value
            || ! is_string($delivery->claimed_by ?? null) || $delivery->claimed_by === ''
            || $delivery->claimed_until === null
            || CarbonImmutable::parse((string) $delivery->claimed_until)->lessThanOrEqualTo(CarbonImmutable::now())
            || ($delivery->valid_until !== null
                && CarbonImmutable::parse((string) $delivery->valid_until)->lessThanOrEqualTo(CarbonImmutable::now()))) {
            throw new InvalidArgumentException('Processing notification delivery is unavailable.');
        }
        $row = DB::table('communication_notification_delivery_attempts')->where('id', $attempt->value)
            ->lockForUpdate()->first();
        if ($row === null || $row->delivery_id !== $delivery->id
            || ! is_numeric($row->revision ?? null) || (int) $row->revision !== $expectedRevision
            || $row->state !== NotificationDeliveryAttemptState::Prepared->value) {
            throw new InvalidArgumentException('Prepared notification attempt is unavailable or stale.');
        }
        $revision = $expectedRevision + 1;
        $this->attemptHistory((string) $row->id, $revision, (string) $row->state,
            NotificationDeliveryAttemptState::Dispatching->value, $actor, $reason,
            ['id' => $row->id, 'delivery_id' => $row->delivery_id, 'sequence' => (int) $row->sequence,
                'state' => NotificationDeliveryAttemptState::Dispatching->value, 'revision' => $revision]);
        DB::table('communication_notification_delivery_attempts')->where('id', $row->id)->update([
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
        $delivery = DB::table('communication_notification_deliveries')
            ->where('id', $attemptReference->delivery_id)->lockForUpdate()->first();
        $row = DB::table('communication_notification_delivery_attempts')
            ->where('id', $attempt->value)->lockForUpdate()->first();
        if ($delivery === null || $row === null || $row->delivery_id !== $delivery->id
            || $delivery->state !== NotificationDeliveryState::Processing->value
            || (int) $delivery->revision !== $expectedDeliveryRevision
            || $delivery->claimed_by !== $worker->value || $delivery->claimed_until === null
            || CarbonImmutable::parse((string) $delivery->claimed_until)->lessThanOrEqualTo(CarbonImmutable::now())
            || ($delivery->valid_until !== null
                && CarbonImmutable::parse((string) $delivery->valid_until)->lessThanOrEqualTo(CarbonImmutable::now()))
            || $row->state !== NotificationDeliveryAttemptState::Dispatching->value
            || (int) $row->revision !== $expectedAttemptRevision) {
            throw new InvalidArgumentException('Notification provider dispatch binding is unavailable or stale.');
        }
        foreach ([
            $row->attempt_reference, $row->idempotency_key, $delivery->id, $delivery->channel, $delivery->purpose,
            $delivery->recipient_reference, $row->route_reference, $row->route_context_kind,
            $row->route_context_id, $row->connection_reference, $row->credential_reference,
            $row->sender_identity_reference,
        ] as $value) {
            if (! is_string($value) || trim($value) === '') {
                throw new InvalidArgumentException('Notification provider dispatch binding is incomplete.');
            }
        }
        foreach ([$row->route_version, $row->connection_version, $row->credential_generation] as $value) {
            if (! is_numeric($value) || (int) $value < 1) {
                throw new InvalidArgumentException('Notification provider dispatch binding is incomplete.');
            }
        }
        if (! in_array($row->route_context_kind, ['main', 'provider', 'customer'], true)) {
            throw new InvalidArgumentException('Notification provider dispatch context is unavailable.');
        }

        return [
            'attempt_reference' => $row->attempt_reference,
            'idempotency_key' => $row->idempotency_key,
            'delivery_id' => $delivery->id,
            'channel' => $delivery->channel,
            'purpose' => $delivery->purpose,
            'recipient_reference' => $delivery->recipient_reference,
            'route_reference' => $row->route_reference,
            'route_version' => (int) $row->route_version,
            'route_context_kind' => $row->route_context_kind,
            'route_context_id' => $row->route_context_id,
            'connection_reference' => $row->connection_reference,
            'connection_version' => (int) $row->connection_version,
            'credential_reference' => $row->credential_reference,
            'credential_generation' => (int) $row->credential_generation,
            'sender_identity_reference' => $row->sender_identity_reference,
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
        $delivery = DB::table('communication_notification_deliveries')
            ->where('id', $attemptReference->delivery_id)->lockForUpdate()->first();
        $row = DB::table('communication_notification_delivery_attempts')
            ->where('id', $attempt->value)->lockForUpdate()->first();
        if ($delivery === null || $row === null || $row->delivery_id !== $delivery->id
            || $delivery->channel !== ProviderChannel::Email->value
            || $delivery->state !== NotificationDeliveryState::AwaitingEvidence->value
            || $row->state !== NotificationDeliveryAttemptState::AwaitingEvidence->value) {
            throw new InvalidArgumentException('Notification provider evidence Attempt is unavailable or stale.');
        }
        foreach ([$row->attempt_reference, $delivery->recipient_reference, $row->connection_reference,
            $row->credential_reference] as $value) {
            if (! is_string($value) || trim($value) === '') {
                throw new InvalidArgumentException('Notification provider evidence binding is incomplete.');
            }
        }
        foreach ([$row->revision, $delivery->revision, $row->connection_version,
            $row->credential_generation] as $value) {
            if (! is_numeric($value) || (int) $value < 1) {
                throw new InvalidArgumentException('Notification provider evidence binding is incomplete.');
            }
        }

        return [
            'attempt_reference' => $row->attempt_reference,
            'attempt_revision' => (int) $row->revision,
            'delivery_revision' => (int) $delivery->revision,
            'recipient_reference' => $delivery->recipient_reference,
            'connection_reference' => $row->connection_reference,
            'connection_version' => (int) $row->connection_version,
            'credential_reference' => $row->credential_reference,
            'credential_generation' => (int) $row->credential_generation,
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
        if ($row === null || ! is_numeric($row->revision ?? null) || (int) $row->revision !== $expectedRevision) {
            throw new InvalidArgumentException('Notification attempt is unavailable or stale.');
        }
        $current = NotificationDeliveryAttemptState::from((string) $row->state);
        if (! $current->allowsTransitionTo($next)) {
            throw new InvalidArgumentException('Notification attempt transition is unavailable.');
        }
        if ($next === NotificationDeliveryAttemptState::Closed) {
            if ($outcome === NotificationDeliveryAttemptOutcome::NotDispatched) {
                if ($current !== NotificationDeliveryAttemptState::Prepared) {
                    throw new InvalidArgumentException('Not-dispatched outcome requires a prepared attempt.');
                }
            } else {
                $this->requireUnambiguousTerminalEvidence((string) $row->id);
                $requiredEvidence = match ($outcome) {
                    NotificationDeliveryAttemptOutcome::ConfirmedRejected
                        => [NotificationDeliveryEvidenceType::ProviderRejected,
                            NotificationDeliveryEvidenceType::SubmissionRejected],
                    NotificationDeliveryAttemptOutcome::ConfirmedNonDelivery
                        => NotificationDeliveryEvidenceType::ConfirmedNonDelivery,
                    NotificationDeliveryAttemptOutcome::ConfirmedDelivered
                        => NotificationDeliveryEvidenceType::ConfirmedDelivered,
                    NotificationDeliveryAttemptOutcome::AcceptedWithoutConfirmation
                        => NotificationDeliveryEvidenceType::ProviderAccepted,
                    NotificationDeliveryAttemptOutcome::InternallyPersisted
                        => NotificationDeliveryEvidenceType::InternalPersistenceConfirmed,
                    default => null,
                };
                if ($requiredEvidence !== null && ! DB::table('communication_notification_delivery_evidence')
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
        $snapshot = ['id' => $row->id, 'delivery_id' => $row->delivery_id, 'sequence' => (int) $row->sequence,
            'state' => $next->value, 'outcome' => $outcome?->value, 'revision' => $revision];
        $this->attemptHistory((string) $row->id, $revision, $current->value, $next->value, $actor, $reason, $snapshot);
        DB::table('communication_notification_delivery_attempts')->where('id', $row->id)->update([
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
        $deliveryRow = DB::table('communication_notification_deliveries')->where('id', $attemptReference->delivery_id)
            ->lockForUpdate()->first();
        $attemptRow = DB::table('communication_notification_delivery_attempts')->where('id', $attempt->value)
            ->lockForUpdate()->first();
        if ($deliveryRow === null || $attemptRow === null || $attemptRow->delivery_id !== $deliveryRow->id) {
            throw new InvalidArgumentException('Notification delivery attempt is unavailable.');
        }
        $attemptState = NotificationDeliveryAttemptState::tryFrom((string) $attemptRow->state);
        if ($attemptState === null || ! in_array($attemptState, [
            NotificationDeliveryAttemptState::Dispatching,
            NotificationDeliveryAttemptState::AwaitingEvidence,
            NotificationDeliveryAttemptState::Closed,
        ], true) || ($attemptState === NotificationDeliveryAttemptState::Closed
            && $attemptRow->outcome === NotificationDeliveryAttemptOutcome::NotDispatched->value)) {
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
            if ($existing->provider_reference !== $providerReference
                || ! CarbonImmutable::parse((string) $existing->observed_at)->equalTo($observedAt)) {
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
                'attempt_id' => $attempt->value, 'attempt_reference' => $attemptRow->attempt_reference,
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
            ProviderEmailSubmissionState::AcceptedWithoutDeliveryConfirmation
                => NotificationDeliveryEvidenceType::DispatchSubmitted,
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
        if ($existing !== null && $existing->evidence_type !== $type->value) {
            throw new InvalidArgumentException('Notification provider submission result conflicts with the Attempt.');
        }
        $this->recordEvidence($attempt, $type, $evidenceReference, null, $observedAt, $actor, $reason);

        $row = DB::table('communication_notification_delivery_attempts')->where('id', $attemptId)
            ->lockForUpdate()->first(['delivery_id', 'revision', 'state']);
        if ($row === null) {
            throw new InvalidArgumentException('Notification provider submission Attempt is unavailable.');
        }
        if ($row->state !== NotificationDeliveryAttemptState::Dispatching->value) {
            return $attempt;
        }

        if ($result->state === ProviderEmailSubmissionState::Rejected) {
            $this->transitionAttempt($attempt, (int) $row->revision,
                NotificationDeliveryAttemptState::Closed, NotificationDeliveryAttemptOutcome::ConfirmedRejected,
                $actor, 'provider submission rejected');
            $delivery = DB::table('communication_notification_deliveries')->where('id', $row->delivery_id)
                ->lockForUpdate()->first(['revision']);
            if ($delivery === null) {
                throw new InvalidArgumentException('Notification provider submission delivery is unavailable.');
            }
            $this->transitionDelivery(CanonicalIdentifier::fromString($row->delivery_id), (int) $delivery->revision,
                NotificationDeliveryState::Failed, $actor, 'provider submission rejected');

            return $attempt;
        }

        $outcome = $result->state === ProviderEmailSubmissionState::AcceptedWithoutDeliveryConfirmation
            ? NotificationDeliveryAttemptOutcome::AcceptedWithoutConfirmation : null;
        $reason = $result->state === ProviderEmailSubmissionState::OutcomeUnknown
            ? 'provider submission outcome unknown' : 'provider submission accepted';
        $this->transitionAttempt($attempt, (int) $row->revision,
            NotificationDeliveryAttemptState::AwaitingEvidence, $outcome, $actor, $reason);
        $delivery = DB::table('communication_notification_deliveries')->where('id', $row->delivery_id)
            ->lockForUpdate()->first(['revision']);
        if ($delivery === null) {
            throw new InvalidArgumentException('Notification provider submission delivery is unavailable.');
        }
        $this->transitionDelivery(CanonicalIdentifier::fromString($row->delivery_id), (int) $delivery->revision,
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
        // Keep delivery -> attempt lock order consistent with terminal transitions and retries.
        $deliveryRow = DB::table('communication_notification_deliveries')->where('id', $attemptReference->delivery_id)
            ->lockForUpdate()->first();
        $attemptRow = DB::table('communication_notification_delivery_attempts')->where('id', $attempt->value)
            ->lockForUpdate()->first();
        if ($attemptRow === null || $attemptRow->delivery_id !== $deliveryRow?->id
            || (int) $attemptRow->revision !== $expectedAttemptRevision
            || ! in_array($attemptRow->state, [NotificationDeliveryAttemptState::Dispatching->value,
                NotificationDeliveryAttemptState::AwaitingEvidence->value], true)) {
            throw new InvalidArgumentException('Notification attempt is unavailable or stale for reconciliation.');
        }
        if ($deliveryRow === null || (int) $deliveryRow->revision !== $expectedDeliveryRevision
            || ! in_array($deliveryRow->state, [NotificationDeliveryState::Processing->value,
                NotificationDeliveryState::AwaitingEvidence->value], true)) {
            throw new InvalidArgumentException('Notification delivery is unavailable or stale for reconciliation.');
        }
        $evidence = DB::table('communication_notification_delivery_evidence')
            ->where('attempt_id', $attempt->value)->orderByDesc('recorded_at')->lockForUpdate()->get();
        $types = $evidence->pluck('evidence_type')->all();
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
            in_array(NotificationDeliveryEvidenceType::ConfirmedDelivered->value, $types, true)
                => [NotificationDeliveryAttemptOutcome::ConfirmedDelivered, NotificationDeliveryState::Completed],
            in_array(NotificationDeliveryEvidenceType::InternalPersistenceConfirmed->value, $types, true)
                => [NotificationDeliveryAttemptOutcome::InternallyPersisted, NotificationDeliveryState::Completed],
            in_array(NotificationDeliveryEvidenceType::ConfirmedNonDelivery->value, $types, true)
                => [NotificationDeliveryAttemptOutcome::ConfirmedNonDelivery, NotificationDeliveryState::Failed],
            in_array(NotificationDeliveryEvidenceType::ProviderRejected->value, $types, true)
                || in_array(NotificationDeliveryEvidenceType::SubmissionRejected->value, $types, true)
                => [NotificationDeliveryAttemptOutcome::ConfirmedRejected, NotificationDeliveryState::Failed],
            default => null,
        };
        if ($outcome === null) {
            throw new InvalidArgumentException('Notification delivery evidence does not establish a terminal outcome.');
        }
        $attemptRevision = $this->transitionAttempt($attempt, $expectedAttemptRevision,
            NotificationDeliveryAttemptState::Closed, $outcome[0], $actor, $reason);
        $deliveryRevision = $this->transitionDelivery(CanonicalIdentifier::fromString($attemptRow->delivery_id),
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
        if ($row === null || ! is_numeric($row->revision ?? null) || (int) $row->revision !== $expectedRevision
            || ! in_array($row->state, [NotificationDeliveryState::Processing->value,
                NotificationDeliveryState::AwaitingEvidence->value], true)) {
            throw new InvalidArgumentException('Notification delivery is unavailable or stale for controlled retry.');
        }
        $attempt = DB::table('communication_notification_delivery_attempts')
            ->where('delivery_id', $delivery->value)->orderByDesc('sequence')->lockForUpdate()->first();
        if ($attempt === null || $attempt->state !== NotificationDeliveryAttemptState::Closed->value) {
            throw new InvalidArgumentException('Notification delivery has no closed attempt for controlled retry.');
        }
        $outcome = NotificationDeliveryAttemptOutcome::tryFrom((string) $attempt->outcome);
        if ($outcome === null || ! in_array($outcome, [NotificationDeliveryAttemptOutcome::NotDispatched,
            NotificationDeliveryAttemptOutcome::ConfirmedRejected,
            NotificationDeliveryAttemptOutcome::ConfirmedNonDelivery], true)) {
            throw new InvalidArgumentException('Notification delivery outcome is uncertain; blind retry is prohibited.');
        }
        if ($outcome === NotificationDeliveryAttemptOutcome::NotDispatched
            && DB::table('communication_notification_delivery_attempt_history')->where('attempt_id', $attempt->id)
                ->where('to_state', NotificationDeliveryAttemptState::Dispatching->value)->exists()) {
            throw new InvalidArgumentException('Notification delivery dispatch outcome is uncertain; retry is prohibited.');
        }
        $evidence = DB::table('communication_notification_delivery_evidence')
            ->where('attempt_id', $attempt->id)->get(['evidence_type']);
        if ($outcome === NotificationDeliveryAttemptOutcome::NotDispatched && $evidence->isNotEmpty()) {
            throw new InvalidArgumentException('Notification delivery has dispatch evidence; retry is prohibited.');
        }
        if ($evidence->contains(static fn (object $row): bool => in_array($row->evidence_type, [
            NotificationDeliveryEvidenceType::OutcomeUnknown->value,
            NotificationDeliveryEvidenceType::Conflicting->value,
        ], true))) {
            throw new InvalidArgumentException('Notification delivery evidence remains uncertain; retry is prohibited.');
        }
        if ($outcome === NotificationDeliveryAttemptOutcome::ConfirmedRejected
            && ! DB::table('communication_notification_delivery_evidence')->where('attempt_id', $attempt->id)
                ->whereIn('evidence_type', [NotificationDeliveryEvidenceType::ProviderRejected->value,
                    NotificationDeliveryEvidenceType::SubmissionRejected->value])->exists()) {
            throw new InvalidArgumentException('Provider rejection evidence is unavailable for controlled retry.');
        }
        if ($outcome === NotificationDeliveryAttemptOutcome::ConfirmedNonDelivery
            && ! DB::table('communication_notification_delivery_evidence')->where('attempt_id', $attempt->id)
                ->where('evidence_type', NotificationDeliveryEvidenceType::ConfirmedNonDelivery->value)->exists()) {
            throw new InvalidArgumentException('Non-delivery evidence is unavailable for controlled retry.');
        }
        $terminalEvidenceTypes = DB::table('communication_notification_delivery_evidence')
            ->where('attempt_id', $attempt->id)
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

        $next = $row->valid_until !== null
            && CarbonImmutable::parse((string) $row->valid_until)->lessThanOrEqualTo(CarbonImmutable::now())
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
        if ($row === null || $row->state !== NotificationDeliveryState::Processing->value
            || ! is_numeric($row->revision ?? null) || (int) $row->revision !== $expectedRevision
            || $row->claimed_by !== $worker->value || $row->claimed_until === null
            || CarbonImmutable::parse((string) $row->claimed_until)->greaterThan(CarbonImmutable::now())) {
            throw new InvalidArgumentException('Expired notification delivery claim is unavailable or stale.');
        }
        $attempts = DB::table('communication_notification_delivery_attempts')
            ->where('delivery_id', $delivery->value)->orderByDesc('sequence')->lockForUpdate()->get();
        foreach ($attempts as $attempt) {
            if (in_array($attempt->state, [NotificationDeliveryAttemptState::Dispatching->value,
                NotificationDeliveryAttemptState::AwaitingEvidence->value], true)) {
                throw new InvalidArgumentException('Expired claim has an uncertain attempt; blind recovery is prohibited.');
            }
        }
        $latest = $attempts->first();
        if ($latest !== null && $latest->state === NotificationDeliveryAttemptState::Prepared->value) {
            $this->transitionAttempt(CanonicalIdentifier::fromString($latest->id), (int) $latest->revision,
                NotificationDeliveryAttemptState::Cancelled, null, $worker, $reason);
        } elseif ($latest !== null && $latest->state !== NotificationDeliveryAttemptState::Cancelled->value) {
            throw new InvalidArgumentException('Expired claim requires explicit outcome reconciliation.');
        }

        $next = $row->valid_until !== null
            && CarbonImmutable::parse((string) $row->valid_until)->lessThanOrEqualTo(CarbonImmutable::now())
            ? NotificationDeliveryState::Expired
            : NotificationDeliveryState::Pending;

        return $this->transitionDeliveryLocked($row, $next, $worker, $reason);
    }

    private function transitionDeliveryLocked(object $row, NotificationDeliveryState $next,
        CanonicalIdentifier $actor, string $reason): int
    {
        $current = NotificationDeliveryState::from((string) $row->state);
        if (! $current->allowsTransitionTo($next) || ! is_numeric($row->revision ?? null)) {
            throw new InvalidArgumentException('Notification delivery transition is unavailable.');
        }
        $revision = (int) $row->revision + 1;
        $this->deliveryHistory((string) $row->id, $revision, $current->value, $next->value, $actor, $reason,
            $this->rowSnapshot($row, $next->value, $revision));
        DB::table('communication_notification_deliveries')->where('id', $row->id)->update([
            'state' => $next->value, 'revision' => $revision,
            'claimed_by' => $next === NotificationDeliveryState::Processing ? $row->claimed_by : null,
            'claimed_until' => $next === NotificationDeliveryState::Processing ? $row->claimed_until : null,
            'actor_reference' => $actor->value, 'reason' => $reason, 'updated_at' => now(),
        ]);

        return $revision;
    }

    /** @param object{channel:string,purpose:string} $delivery */
    private function validateRouteBinding(object $delivery, ?ProviderRouteSelectionCandidate $route): void
    {
        if ($route === null) {
            return;
        }
        if ($route->channel->value !== $delivery->channel || $route->purpose !== $delivery->purpose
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
        return ['id' => $row->id, 'source_occurrence_id' => $row->source_occurrence_id,
            'policy_version_id' => $row->policy_version_id, 'source_intent_id' => $row->source_intent_id,
            'recipient_reference' => $row->recipient_reference,
            'purpose' => $row->purpose, 'channel' => $row->channel, 'state' => $state,
            'idempotency_key' => $row->idempotency_key, 'revision' => $revision];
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
        if ($row === null || $row->state !== NotificationIntentState::Processing->value
            || $row->occurrence_id !== $occurrence->value || $row->policy_version_id !== $policyVersion->value
            || $row->purpose !== $purpose) {
            throw new InvalidArgumentException('Processing notification intent binding is unavailable.');
        }
    }

    private function validateCompletedIntentBinding(object $delivery): void
    {
        if ($delivery->source_intent_id === null) {
            return;
        }
        $intent = DB::table('communication_notification_intents')->where('id', $delivery->source_intent_id)
            ->lockForUpdate()->first();
        if ($intent === null || $intent->state !== NotificationIntentState::Completed->value
            || $intent->occurrence_id !== $delivery->source_occurrence_id
            || $intent->policy_version_id !== $delivery->policy_version_id
            || $intent->purpose !== $delivery->purpose) {
            throw new InvalidArgumentException('Completed notification intent binding is unavailable.');
        }
    }

    private function requireTerminalDeliveryEvidence(string $deliveryId, NotificationDeliveryState $next): void
    {
        $attempt = DB::table('communication_notification_delivery_attempts')
            ->where('delivery_id', $deliveryId)->orderByDesc('sequence')->lockForUpdate()->first();
        if ($attempt === null || $attempt->state !== NotificationDeliveryAttemptState::Closed->value) {
            throw new InvalidArgumentException('Terminal notification delivery state requires a closed attempt.');
        }
        $outcome = NotificationDeliveryAttemptOutcome::tryFrom((string) $attempt->outcome);
        $required = match ($next) {
            NotificationDeliveryState::Completed => match ($outcome) {
                NotificationDeliveryAttemptOutcome::ConfirmedDelivered
                    => NotificationDeliveryEvidenceType::ConfirmedDelivered,
                NotificationDeliveryAttemptOutcome::InternallyPersisted
                    => NotificationDeliveryEvidenceType::InternalPersistenceConfirmed,
                default => null,
            },
            NotificationDeliveryState::Failed => match ($outcome) {
                NotificationDeliveryAttemptOutcome::ConfirmedRejected
                    => [NotificationDeliveryEvidenceType::ProviderRejected,
                        NotificationDeliveryEvidenceType::SubmissionRejected],
                NotificationDeliveryAttemptOutcome::ConfirmedNonDelivery
                    => NotificationDeliveryEvidenceType::ConfirmedNonDelivery,
                default => null,
            },
            default => null,
        };
        if ($required === null || ! DB::table('communication_notification_delivery_evidence')
            ->where('attempt_id', $attempt->id)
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

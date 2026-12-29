<?php

declare(strict_types=1);

namespace App\Application\Communication;

use App\Shared\Database\DatabaseRow;
use App\Shared\Identity\CanonicalIdentifier;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/** Persists exact Recovery Notice Attempt bindings and provider evidence without retaining addresses or payloads. */
final class RecoveryNoticeAttemptLedger
{
    public function __construct(
        private readonly ?RecoveryNoticeDispatchAdmission $admission = null,
        private readonly ?RecoveryNoticeProviderOutcomeAuditor $auditor = null,
    ) {}

    public function prepare(
        RecoveryNoticeIntent $intent,
        ProviderRouteSelectionCandidate $route,
    ): CanonicalIdentifier {
        $this->requireTransaction();
        if ($intent->principal->event !== RecoveryNoticePurposeContract::SOURCE_EVENT
            || $intent->principal->purpose !== RecoveryNoticePurposeContract::PURPOSE
            || $intent->principal->intentId->value !== $intent->intentId
            || $intent->principal->recipientAccount->value !== $intent->accountId
            || $intent->deliveryId === ''
            || $route->purpose !== RecoveryNoticePurposeContract::PURPOSE
            || $route->channel !== ProviderChannel::Email
            || $route->contextKind !== $intent->principal->contextKind
            || $route->contextId->value !== $intent->principal->contextId->value
            || $route->routeVersion === null || $route->connectionId === null
            || $route->connectionVersion === null || $route->credentialReference === null
            || $route->credentialGeneration === null) {
            throw new InvalidArgumentException('Recovery Notice Attempt admission is unavailable.');
        }

        $delivery = DB::table('recovery_notice_deliveries as d')->join('user_masters as m', 'm.id', '=', 'd.account_id')
            ->where('d.id', $intent->deliveryId)->where('d.intent_id', $intent->intentId)
            ->where('d.account_id', $intent->accountId)->where('m.id', $intent->accountId)
            ->where('d.purpose', RecoveryNoticePurposeContract::PURPOSE)
            ->where('d.channel', ProviderChannel::Email->value)->where('d.state', RecoveryNoticeDeliveryState::Pending->value)
            ->where('m.email_verified', true)->lockForUpdate()->first(['d.id', 'd.account_id', 'm.email']);
        if ($delivery === null || ! is_string($delivery->id ?? null) || ! is_string($delivery->email ?? null)
            || ! RecoveryNoticeEmailEligibility::accepts(true, $delivery->email)) {
            throw new InvalidArgumentException('Pending Recovery Notice Delivery is unavailable.');
        }
        $sequence = $this->nextSequence('recovery_notice_delivery_attempts', 'delivery_id', $intent->deliveryId);
        $applicationKey = config('app.key');
        if (! is_string($applicationKey) || $applicationKey === '') {
            throw new InvalidArgumentException('Recovery Notice Attempt admission is unavailable.');
        }
        $id = CanonicalIdentifier::generate();
        $attemptReference = 'recovery-notice.'.$id->value;
        $idempotencyKey = 'recovery_notice_'.$delivery->id.'_'.$sequence;
        $now = now();
        DB::table('recovery_notice_delivery_attempts')->insert([
            'id' => $id->value,
            'delivery_id' => $delivery->id,
            'sequence' => $sequence,
            'state' => RecoveryNoticeAttemptState::Prepared->value,
            'outcome' => null,
            'route_id' => $route->route->value,
            'route_version' => $route->routeVersion,
            'connection_id' => $route->connectionId->value,
            'connection_version' => $route->connectionVersion,
            'credential_reference' => $route->credentialReference,
            'credential_generation' => $route->credentialGeneration,
            'recipient_fingerprint' => hash_hmac('sha256', mb_strtolower(trim($delivery->email)), $applicationKey),
            'idempotency_key' => $idempotencyKey,
            'attempt_reference' => $attemptReference,
            'provider_reference' => null,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $this->history($id, 1, null, RecoveryNoticeAttemptState::Prepared, null, null, 'attempt_prepared');

        return $id;
    }

    /** Revalidates exact current recipient/route bindings and delegates all central checks immediately before adapter entry. */
    public function beginDispatch(RecoveryNoticeIntent $intent, CanonicalIdentifier $attempt,
        ProviderRouteSelectionCandidate $route): void
    {
        $this->requireTransaction();
        if ($this->admission === null) {
            throw new InvalidArgumentException('Recovery Notice current dispatch admission is unavailable.');
        }
        $row = $this->lockAttempt($attempt, RecoveryNoticeAttemptState::Prepared);
        if ($row['delivery_id'] !== $intent->deliveryId || $row['intent_id'] !== $intent->intentId
            || $row['account_id'] !== $intent->accountId || $row['route_id'] !== $route->route->value
            || $row['route_version'] !== $route->routeVersion || $row['connection_id'] !== $route->connectionId?->value
            || $row['connection_version'] !== $route->connectionVersion
            || $row['credential_reference'] !== $route->credentialReference
            || $row['credential_generation'] !== $route->credentialGeneration) {
            throw new InvalidArgumentException('Recovery Notice dispatch binding is stale or mismatched.');
        }
        $destination = DB::table('user_masters')->where('id', $intent->accountId)->lockForUpdate()->first(['email', 'email_verified']);
        $applicationKey = config('app.key');
        if (! is_object($destination) || ($destination->email_verified ?? null) !== true
            || ! is_string($destination->email ?? null) || ! RecoveryNoticeEmailEligibility::accepts(true, $destination->email)
            || ! is_string($applicationKey) || $applicationKey === ''
            || ! hash_equals($row['recipient_fingerprint'], hash_hmac('sha256', mb_strtolower(trim($destination->email)), $applicationKey))) {
            throw new InvalidArgumentException('Recovery Notice destination is unavailable or changed.');
        }
        $this->admission->assertCurrent($intent, $route);
        $this->transition($attempt, RecoveryNoticeAttemptState::Prepared, RecoveryNoticeAttemptState::Dispatching,
            null, null, 'dispatch_admitted');
        $this->transitionDelivery($attempt, RecoveryNoticeDeliveryState::Pending, RecoveryNoticeDeliveryState::Processing, 'dispatch_admitted');
    }

    /** Permanently closes an exact pre-dispatch Attempt without creating an external effect. */
    public function cancelPrepared(CanonicalIdentifier $attempt, string $reason = 'dispatch_cutoff'): void
    {
        $this->requireTransaction();
        $this->validateCancellationReason($reason);
        $this->transition($attempt, RecoveryNoticeAttemptState::Prepared, RecoveryNoticeAttemptState::Cancelled,
            RecoveryNoticeAttemptOutcome::NotDispatched, null, $reason);
    }

    /** Close a still-prepared attempt when cleanup races with another lifecycle worker. */
    public function cancelPreparedIfOpen(CanonicalIdentifier $attempt, string $reason = 'dispatch_not_started'): bool
    {
        $this->requireTransaction();
        $this->validateCancellationReason($reason);
        $row = $this->lockAttempt($attempt);
        if ($row['state'] !== RecoveryNoticeAttemptState::Prepared->value) {
            return false;
        }
        $this->transitionLocked($row, RecoveryNoticeAttemptState::Cancelled,
            RecoveryNoticeAttemptOutcome::NotDispatched, null, $reason);

        return true;
    }

    public function recordSubmission(CanonicalIdentifier $attempt, ProviderEmailSubmissionResult $result): void
    {
        $row = $this->lockAttempt($attempt);
        if ($row['state'] !== RecoveryNoticeAttemptState::Dispatching->value) {
            throw new InvalidArgumentException('Dispatching Recovery Notice Attempt is unavailable.');
        }
        [$state, $outcome] = match ($result->state) {
            ProviderEmailSubmissionState::AcceptedWithoutDeliveryConfirmation => [RecoveryNoticeAttemptState::AwaitingEvidence, RecoveryNoticeAttemptOutcome::AcceptedWithoutConfirmation],
            ProviderEmailSubmissionState::Rejected => [RecoveryNoticeAttemptState::Closed, RecoveryNoticeAttemptOutcome::ConfirmedRejected],
            ProviderEmailSubmissionState::OutcomeUnknown => [RecoveryNoticeAttemptState::AwaitingEvidence, RecoveryNoticeAttemptOutcome::OutcomeUnknown],
        };
        $this->transitionLocked($row, $state, $outcome, null, $result->transportStatus === null ? 'submission_result' : 'submission_http_'.$result->transportStatus);
        [$deliveryState, $reason] = match ($result->state) {
            ProviderEmailSubmissionState::AcceptedWithoutDeliveryConfirmation => [RecoveryNoticeDeliveryState::AwaitingEvidence, 'provider_accepted'],
            ProviderEmailSubmissionState::Rejected => [RecoveryNoticeDeliveryState::Failed, 'provider_rejected'],
            ProviderEmailSubmissionState::OutcomeUnknown => [RecoveryNoticeDeliveryState::AwaitingEvidence, 'provider_outcome_unknown'],
        };
        $this->transitionDelivery($attempt, RecoveryNoticeDeliveryState::Processing, $deliveryState, $reason);
        $this->auditOutcome($attempt, $outcome);
    }

    /** @return array{inquiry:ProviderEmailEvidenceInquiry,connection:string,version:int} */
    public function evidenceSnapshot(CanonicalIdentifier $attempt): array
    {
        $row = $this->lockAttempt($attempt, RecoveryNoticeAttemptState::AwaitingEvidence);
        $destination = DB::table('user_masters')->where('id', $row['account_id'])
            ->lockForUpdate()->first(['email', 'email_verified']);
        $key = config('app.key');
        if ($destination === null) {
            throw new InvalidArgumentException('Recovery Notice evidence recipient unavailable.');
        }
        $email = DatabaseRow::string($destination, 'email');
        $emailVerified = DatabaseRow::boolean($destination, 'email_verified');
        if (! is_string($key) || $key === ''
            || ! RecoveryNoticeEmailEligibility::accepts($emailVerified, $email)
            || ! hash_equals($row['recipient_fingerprint'], hash_hmac('sha256', mb_strtolower(trim($email)), $key))) {
            throw new InvalidArgumentException('Recovery Notice evidence recipient unavailable.');
        }

        return [
            'inquiry' => new ProviderEmailEvidenceInquiry($row['attempt_reference'], $email),
            'connection' => $row['connection_id'],
            'version' => $row['connection_version'],
        ];
    }

    public function reconcile(CanonicalIdentifier $attempt, ProviderEmailEvidenceResult $result): void
    {
        $row = $this->lockAttempt($attempt);
        if (! hash_equals($row['attempt_reference'], $result->attemptReference)
            || ! in_array($row['state'], [RecoveryNoticeAttemptState::Dispatching->value, RecoveryNoticeAttemptState::AwaitingEvidence->value,
                RecoveryNoticeAttemptState::Closed->value], true)) {
            throw new InvalidArgumentException('Recovery Notice evidence is not bound to an outstanding exact Attempt.');
        }
        if ($row['state'] === RecoveryNoticeAttemptState::Closed->value) {
            if ($result->state === ProviderEmailEvidenceState::ConfirmedDelivered
                && $row['outcome'] === RecoveryNoticeAttemptOutcome::ConfirmedDelivered->value
                && $row['provider_reference'] === $result->providerReference) {
                return;
            }
            if ($result->state === ProviderEmailEvidenceState::ConfirmedNonDelivery
                && $row['outcome'] === RecoveryNoticeAttemptOutcome::ConfirmedNonDelivery->value
                && $row['provider_reference'] === $result->providerReference) {
                return;
            }
            $this->appendObservation($row, RecoveryNoticeAttemptOutcome::ConflictingEvidence, $result->providerReference,
                'late_terminal_evidence');
            $this->auditOutcome($attempt, RecoveryNoticeAttemptOutcome::ConflictingEvidence);

            return;
        }
        if ($row['state'] === RecoveryNoticeAttemptState::Dispatching->value) {
            throw new InvalidArgumentException('A submission result is required before evidence reconciliation.');
        }

        if ($result->state === ProviderEmailEvidenceState::ConfirmedDelivered) {
            $this->transitionLocked($row, RecoveryNoticeAttemptState::Closed, RecoveryNoticeAttemptOutcome::ConfirmedDelivered,
                $result->providerReference, 'delivery_confirmed');
            $this->transitionDelivery($attempt, RecoveryNoticeDeliveryState::AwaitingEvidence, RecoveryNoticeDeliveryState::Completed,
                'delivery_confirmed');
            $this->auditOutcome($attempt, RecoveryNoticeAttemptOutcome::ConfirmedDelivered);

            return;
        }

        if ($result->state === ProviderEmailEvidenceState::ConfirmedNonDelivery) {
            $this->transitionLocked($row, RecoveryNoticeAttemptState::Closed, RecoveryNoticeAttemptOutcome::ConfirmedNonDelivery,
                $result->providerReference, 'non_delivery_confirmed');
            $this->transitionDelivery($attempt, RecoveryNoticeDeliveryState::AwaitingEvidence, RecoveryNoticeDeliveryState::Failed,
                'provider_non_delivery');
            $this->auditOutcome($attempt, RecoveryNoticeAttemptOutcome::ConfirmedNonDelivery);

            return;
        }

        $outcome = $result->state === ProviderEmailEvidenceState::ConflictingEvidence
            ? RecoveryNoticeAttemptOutcome::ConflictingEvidence : RecoveryNoticeAttemptOutcome::OutcomeUnknown;
        $this->appendObservation($row, $outcome, null,
            $result->transportStatus === null ? 'evidence_unresolved' : 'evidence_http_'.$result->transportStatus);
        $this->auditOutcome($attempt, $outcome);
    }

    private function auditOutcome(CanonicalIdentifier $attempt, RecoveryNoticeAttemptOutcome $outcome): void
    {
        if ($this->auditor === null) {
            throw new InvalidArgumentException('Recovery Notice provider outcome audit is unavailable.');
        }
        $this->auditor->record($attempt, $outcome->value);
    }

    /** @param array{id:string,state:string,outcome:?string,attempt_reference:string,provider_reference:?string} $row */
    private function appendObservation(array $row, RecoveryNoticeAttemptOutcome $outcome, ?string $providerReference, string $reason): void
    {
        $this->requireTransaction();
        $sequence = $this->nextSequence('recovery_notice_delivery_attempt_history', 'attempt_id', $row['id']);
        DB::table('recovery_notice_delivery_attempt_history')->insert([
            'id' => CanonicalIdentifier::generate()->value,
            'attempt_id' => $row['id'],
            'sequence' => $sequence,
            'from_state' => $row['state'],
            'to_state' => $row['state'],
            'outcome' => $outcome->value,
            'evidence_reference' => $providerReference,
            'reason' => $reason,
            'recorded_at' => now(),
        ]);
    }

    private function transition(CanonicalIdentifier $attempt, RecoveryNoticeAttemptState $expected,
        RecoveryNoticeAttemptState $next, ?RecoveryNoticeAttemptOutcome $outcome, ?string $evidence, string $reason): void
    {
        $this->transitionLocked($this->lockAttempt($attempt, $expected), $next, $outcome, $evidence, $reason);
    }

    /** @param array{id:string,state:string,outcome:?string,attempt_reference:string,provider_reference:?string} $row */
    private function transitionLocked(array $row, RecoveryNoticeAttemptState $next,
        ?RecoveryNoticeAttemptOutcome $outcome, ?string $evidence, string $reason): void
    {
        $this->requireTransaction();
        $from = RecoveryNoticeAttemptState::from($row['state']);
        $sequence = $this->nextSequence('recovery_notice_delivery_attempt_history', 'attempt_id', $row['id']);
        $changed = DB::table('recovery_notice_delivery_attempts')->where('id', $row['id'])->where('state', $from->value)->update([
            'state' => $next->value,
            'outcome' => $outcome?->value,
            'provider_reference' => $evidence ?? $row['provider_reference'],
            'updated_at' => now(),
        ]);
        if ($changed !== 1) {
            throw new InvalidArgumentException('Recovery Notice Attempt changed concurrently.');
        }
        DB::table('recovery_notice_delivery_attempt_history')->insert([
            'id' => CanonicalIdentifier::generate()->value,
            'attempt_id' => $row['id'],
            'sequence' => $sequence,
            'from_state' => $from->value,
            'to_state' => $next->value,
            'outcome' => $outcome?->value,
            'evidence_reference' => $evidence,
            'reason' => $reason,
            'recorded_at' => now(),
        ]);
    }

    /** @return array{id:string,state:string,outcome:?string,attempt_reference:string,provider_reference:?string,delivery_id:string,intent_id:string,account_id:string,route_id:string,route_version:int,connection_id:string,connection_version:int,credential_reference:string,credential_generation:int,recipient_fingerprint:string} */
    private function lockAttempt(CanonicalIdentifier $attempt, ?RecoveryNoticeAttemptState $expected = null): array
    {
        $this->requireTransaction();
        $query = DB::table('recovery_notice_delivery_attempts')->where('id', $attempt->value)->lockForUpdate();
        if ($expected !== null) {
            $query->where('state', $expected->value);
        }
        $row = $query->first(['id', 'delivery_id', 'state', 'outcome', 'attempt_reference', 'provider_reference',
            'route_id', 'route_version', 'connection_id', 'connection_version', 'credential_reference',
            'credential_generation', 'recipient_fingerprint']);
        $delivery = is_object($row) && is_string($row->delivery_id ?? null)
            ? DB::table('recovery_notice_deliveries')->where('id', $row->delivery_id)->first(['intent_id', 'account_id']) : null;
        $outcome = is_object($row) ? ($row->outcome ?? null) : null;
        $providerReference = is_object($row) ? ($row->provider_reference ?? null) : null;
        if (! is_object($row) || ! is_object($delivery) || ! is_string($row->id ?? null)
            || ! is_string($delivery->intent_id ?? null) || ! is_string($delivery->account_id ?? null)
            || ! is_string($row->delivery_id ?? null) || ! is_string($row->state ?? null)
            || (! is_string($outcome) && $outcome !== null)
            || ! is_string($row->attempt_reference ?? null)
            || (! is_string($providerReference) && $providerReference !== null)
            || ! is_string($row->route_id ?? null) || ! is_numeric($row->route_version ?? null)
            || ! is_string($row->connection_id ?? null) || ! is_numeric($row->connection_version ?? null)
            || ! is_string($row->credential_reference ?? null) || ! is_numeric($row->credential_generation ?? null)
            || ! is_string($row->recipient_fingerprint ?? null)) {
            throw new InvalidArgumentException('Recovery Notice Attempt is unavailable.');
        }

        return [
            'id' => $row->id,
            'state' => $row->state,
            'outcome' => $outcome,
            'attempt_reference' => $row->attempt_reference,
            'provider_reference' => $providerReference,
            'delivery_id' => $row->delivery_id,
            'intent_id' => $delivery->intent_id,
            'account_id' => $delivery->account_id,
            'route_id' => $row->route_id,
            'route_version' => (int) $row->route_version,
            'connection_id' => $row->connection_id,
            'connection_version' => (int) $row->connection_version,
            'credential_reference' => $row->credential_reference,
            'credential_generation' => (int) $row->credential_generation,
            'recipient_fingerprint' => $row->recipient_fingerprint,
        ];
    }

    private function history(CanonicalIdentifier $attempt, int $sequence, ?RecoveryNoticeAttemptState $from,
        RecoveryNoticeAttemptState $to, ?RecoveryNoticeAttemptOutcome $outcome, ?string $evidence, string $reason): void
    {
        DB::table('recovery_notice_delivery_attempt_history')->insert([
            'id' => CanonicalIdentifier::generate()->value,
            'attempt_id' => $attempt->value,
            'sequence' => $sequence,
            'from_state' => $from?->value,
            'to_state' => $to->value,
            'outcome' => $outcome?->value,
            'evidence_reference' => $evidence,
            'reason' => $reason,
            'recorded_at' => now(),
        ]);
    }

    private function transitionDelivery(CanonicalIdentifier $attempt, RecoveryNoticeDeliveryState $expected,
        RecoveryNoticeDeliveryState $next, string $reason): void
    {
        $this->requireTransaction();
        $row = DB::table('recovery_notice_delivery_attempts as a')
            ->join('recovery_notice_deliveries as d', 'd.id', '=', 'a.delivery_id')
            ->where('a.id', $attempt->value)->lockForUpdate()
            ->first(['d.id as delivery_id', 'd.intent_id', 'd.account_id', 'd.state']);
        if (! is_object($row) || ! is_string($row->delivery_id ?? null) || ! is_string($row->intent_id ?? null)
            || ! is_string($row->account_id ?? null) || $row->state !== $expected->value) {
            throw new InvalidArgumentException('Recovery Notice Delivery transition is unavailable.');
        }
        $sequence = $this->nextSequence('recovery_notice_delivery_history', 'delivery_id', $row->delivery_id);
        DB::table('recovery_notice_delivery_history')->insert([
            'id' => CanonicalIdentifier::generate()->value,
            'delivery_id' => $row->delivery_id,
            'intent_id' => $row->intent_id,
            'account_id' => $row->account_id,
            'attempt_id' => $attempt->value,
            'sequence' => $sequence,
            'from_state' => $expected->value,
            'to_state' => $next->value,
            'reason' => $reason,
            'recorded_at' => now(),
        ]);
        $changed = DB::table('recovery_notice_deliveries')->where('id', $row->delivery_id)->where('state', $expected->value)
            ->update(['state' => $next->value, 'updated_at' => now()]);
        if ($changed !== 1) {
            throw new InvalidArgumentException('Recovery Notice Delivery changed concurrently.');
        }
    }

    private function nextSequence(string $table, string $column, string $id): int
    {
        $value = DB::table($table)->where($column, $id)->max('sequence');
        if ($value !== null && ! is_numeric($value)) {
            throw new InvalidArgumentException('Recovery Notice history sequence is unavailable.');
        }

        return ($value === null ? 0 : (int) $value) + 1;
    }

    private function validateCancellationReason(string $reason): void
    {
        if (! in_array($reason, ['dispatch_cutoff', 'dispatch_not_started'], true)) {
            throw new InvalidArgumentException('Recovery Notice Attempt cancellation reason is not registered.');
        }
    }

    private function requireTransaction(): void
    {
        if (DB::transactionLevel() < 1) {
            throw new InvalidArgumentException('Recovery Notice Attempt work requires its owning transaction.');
        }
    }
}

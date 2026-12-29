<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Communication\NotificationDeliveryAttemptOutcome;
use App\Application\Communication\NotificationDeliveryAttemptState;
use App\Application\Communication\NotificationDeliveryEvidenceType;
use App\Application\Communication\NotificationDeliveryLedger;
use App\Application\Communication\NotificationDeliveryState;
use App\Application\Communication\NotificationIntentState;
use App\Application\Communication\NotificationTimingLedger;
use App\Application\Communication\ProviderChannel;
use App\Application\Communication\ProviderEmailEvidenceResult;
use App\Application\Communication\ProviderEmailEvidenceState;
use App\Application\Communication\ProviderEmailSubmissionResult;
use App\Application\Communication\ProviderEmailSubmissionState;
use App\Application\Communication\ProviderRouteSelectionCandidate;
use App\Shared\Identity\CanonicalIdentifier;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\TestCase;

final class NotificationDeliveryLedgerTest extends TestCase
{
    use DatabaseTransactions;

    public function test_delivery_materialization_rejects_invalid_reference_identifier_key_and_reason_values(): void
    {
        $ledger = new NotificationDeliveryLedger;
        $delivery = CanonicalIdentifier::generate();
        $actor = CanonicalIdentifier::generate();
        $cases = [
            ['recipient-reference', 'Invalid Purpose', 'email', 'valid-key', 'valid reason',
                'Notification delivery purpose is unavailable.'],
            [' recipient-reference', 'account.security', 'email', 'valid-key-2', 'valid reason',
                'Notification delivery recipient is unavailable.'],
            ['recipient-reference', 'account.security', 'email', '#invalid-key', 'valid reason',
                'Notification delivery idempotency key is unavailable.'],
            ['recipient-reference', 'account.security', 'email', 'valid-key-3', ' invalid reason',
                'Notification delivery operation reason is invalid.'],
        ];

        foreach ($cases as [$recipient, $purpose, $channel, $key, $reason, $message]) {
            try {
                DB::transaction(function () use ($ledger, $delivery, $actor, $recipient, $purpose, $channel, $key, $reason): void {
                    $ledger->materializePending($delivery, null, null, $recipient, $purpose, $channel,
                        $key, CarbonImmutable::now()->addHour(), $actor, $reason);
                });
                self::fail('Invalid notification delivery input was accepted.');
            } catch (InvalidArgumentException $exception) {
                self::assertSame($message, $exception->getMessage());
            }
        }
    }

    public function test_delivery_identity_cannot_be_reused_with_a_different_idempotency_key(): void
    {
        $ledger = new NotificationDeliveryLedger;
        $delivery = CanonicalIdentifier::generate();
        $actor = CanonicalIdentifier::generate();

        $this->expectExceptionMessage('Notification delivery identity already exists.');
        DB::transaction(function () use ($ledger, $delivery, $actor): void {
            $ledger->materializePending($delivery, null, null, 'recipient-reference', 'account.security',
                'email', 'identity-reuse-key-1', CarbonImmutable::now()->addHour(), $actor,
                'materialize identity reuse delivery');
            $ledger->materializePending($delivery, null, null, 'recipient-reference',
                'account.security', 'email', 'identity-reuse-key-2', CarbonImmutable::now()->addHour(), $actor,
                'reject identity reuse delivery');
        });
    }

    public function test_provider_dispatch_and_evidence_snapshots_preserve_exact_non_secret_bindings(): void
    {
        $ledger = new NotificationDeliveryLedger;
        $delivery = CanonicalIdentifier::generate();
        $actor = CanonicalIdentifier::generate();
        $contextId = CanonicalIdentifier::generate();
        $connectionId = CanonicalIdentifier::generate();
        $route = new ProviderRouteSelectionCandidate(
            CanonicalIdentifier::generate(), ProviderChannel::Email, 'account.security', 'main',
            $contextId, 1, 3, $connectionId, 4,
            'credential.reference', 5, 'sender.reference',
        );

        DB::transaction(function () use ($ledger, $delivery, $actor, $contextId, $connectionId, $route): void {
            $ledger->materializePending($delivery, null, null, 'recipient-reference', 'account.security',
                'email', 'snapshot-bindings-key', CarbonImmutable::now()->addHour(), $actor,
                'materialize snapshot bindings');
            $ledger->claimPending($delivery, $actor, CarbonImmutable::now()->addMinute(),
                'claim snapshot bindings');
            $attempt = $ledger->prepareAttempt($delivery, 2, $actor, 'prepare snapshot bindings', $route);
            $ledger->beginAttempt($attempt, 1, $actor, 'begin snapshot bindings');

            self::assertSame([
                'attempt_reference' => 'notification-attempt.'.$attempt->value,
                'idempotency_key' => 'notification_delivery_'.$delivery->value.'_1',
                'delivery_id' => $delivery->value, 'channel' => 'email', 'purpose' => 'account.security',
                'recipient_reference' => 'recipient-reference', 'route_reference' => $route->route->value,
                'route_version' => 3, 'route_context_kind' => 'main', 'route_context_id' => $contextId->value,
                'connection_reference' => $connectionId->value, 'connection_version' => 4,
                'credential_reference' => 'credential.reference', 'credential_generation' => 5,
                'sender_identity_reference' => 'sender.reference',
            ], $ledger->providerDispatchSnapshot($attempt, 2, 2, $actor));

            $ledger->transitionDelivery($delivery, 2, NotificationDeliveryState::AwaitingEvidence,
                $actor, 'await snapshot evidence');
            $ledger->transitionAttempt($attempt, 2, NotificationDeliveryAttemptState::AwaitingEvidence,
                null, $actor, 'await snapshot evidence attempt');

            self::assertSame([
                'attempt_reference' => 'notification-attempt.'.$attempt->value,
                'attempt_revision' => 3, 'delivery_revision' => 3,
                'recipient_reference' => 'recipient-reference',
                'connection_reference' => $connectionId->value, 'connection_version' => 4,
                'credential_reference' => 'credential.reference', 'credential_generation' => 5,
            ], $ledger->providerEvidenceSnapshot($attempt));
        });
    }

    public function test_materialization_claim_and_attempt_boundary_are_durable_and_idempotent(): void
    {
        $ledger = new NotificationDeliveryLedger;
        $delivery = CanonicalIdentifier::generate();
        $actor = CanonicalIdentifier::generate();
        DB::transaction(function () use ($ledger, $delivery, $actor): void {
            $validUntil = CarbonImmutable::now()->addHour();
            $ledger->materializePending($delivery, null, null, 'recipient-reference', 'account.security',
                'email', 'delivery-key-1', $validUntil, $actor, 'materialize notification');
            $ledger->materializePending($delivery, null, null, 'recipient-reference', 'account.security',
                'email', 'delivery-key-1', $validUntil, $actor, 'replay notification');
            self::assertSame(2, $ledger->claimPending($delivery, $actor, CarbonImmutable::now()->addMinute(), 'claim notification'));
            $attempt = $ledger->prepareAttempt($delivery, 2, $actor, 'prepare notification attempt');
            self::assertSame(2, $ledger->beginAttempt($attempt, 1, $actor, 'begin notification attempt'));
            self::assertSame(3, $ledger->transitionAttempt($attempt, 2,
                NotificationDeliveryAttemptState::AwaitingEvidence, NotificationDeliveryAttemptOutcome::AcceptedWithoutConfirmation,
                $actor, 'await notification evidence'));
            self::assertSame(1, DB::table('communication_notification_deliveries')->where('id', $delivery->value)->count());
            self::assertSame(1, DB::table('communication_notification_delivery_attempts')->where('delivery_id', $delivery->value)->count());
        });
    }

    public function test_delivery_materialization_replay_rejects_a_changed_validity_boundary(): void
    {
        $ledger = new NotificationDeliveryLedger;
        $delivery = CanonicalIdentifier::generate();
        $actor = CanonicalIdentifier::generate();
        $this->expectException(InvalidArgumentException::class);

        DB::transaction(function () use ($ledger, $delivery, $actor): void {
            $validUntil = CarbonImmutable::now()->addHour();
            $ledger->materializePending($delivery, null, null, 'recipient-reference', 'account.security',
                'email', 'delivery-validity-binding-key', $validUntil, $actor,
                'materialize validity-bound delivery');
            $ledger->materializePending($delivery, null, null, 'recipient-reference', 'account.security',
                'email', 'delivery-validity-binding-key', $validUntil->addMinute(), $actor,
                'reject changed validity-bound replay');
        });
    }

    public function test_terminal_delivery_and_attempt_transitions_are_rejected(): void
    {
        self::assertFalse(NotificationDeliveryState::Completed->allowsTransitionTo(NotificationDeliveryState::Pending));
        self::assertFalse(NotificationDeliveryAttemptState::Closed->allowsTransitionTo(NotificationDeliveryAttemptState::Dispatching));
        $this->expectException(InvalidArgumentException::class);
        (new NotificationDeliveryLedger)->transitionAttempt(
            CanonicalIdentifier::generate(), 1, NotificationDeliveryAttemptState::Closed, null,
            CanonicalIdentifier::generate(), 'invalid terminal attempt');
    }

    public function test_pending_delivery_with_residual_claim_metadata_cannot_be_claimed(): void
    {
        $ledger = new NotificationDeliveryLedger;
        $delivery = CanonicalIdentifier::generate();
        $actor = CanonicalIdentifier::generate();
        $staleWorker = CanonicalIdentifier::generate();
        $this->expectException(InvalidArgumentException::class);

        DB::transaction(function () use ($ledger, $delivery, $actor, $staleWorker): void {
            $ledger->materializePending($delivery, null, null, 'recipient-reference', 'account.security',
                'email', 'residual-delivery-claim-key', CarbonImmutable::now()->addHour(), $actor,
                'materialize residual claim delivery');
            DB::table('communication_notification_deliveries')->where('id', $delivery->value)->update([
                'claimed_by' => $staleWorker->value, 'claimed_until' => CarbonImmutable::now()->addMinute(),
            ]);
            $ledger->claimPending($delivery, $actor, CarbonImmutable::now()->addMinute(),
                'reject residual delivery claim');
        });
    }

    public function test_attempt_preparation_requires_a_live_delivery_claim(): void
    {
        $ledger = new NotificationDeliveryLedger;
        $delivery = CanonicalIdentifier::generate();
        $actor = CanonicalIdentifier::generate();
        $this->expectException(InvalidArgumentException::class);

        DB::transaction(function () use ($ledger, $delivery, $actor): void {
            $ledger->materializePending($delivery, null, null, 'recipient-reference', 'account.security',
                'email', 'expired-prepare-claim-key', CarbonImmutable::now()->addHour(), $actor,
                'materialize expired prepare claim delivery');
            $ledger->claimPending($delivery, $actor, CarbonImmutable::now()->addMinute(),
                'create expired prepare claim');
            DB::table('communication_notification_deliveries')->where('id', $delivery->value)
                ->update(['claimed_until' => CarbonImmutable::now()->subMinute()]);
            $ledger->prepareAttempt($delivery, 2, $actor, 'reject expired prepare claim');
        });
    }

    public function test_attempt_begin_requires_a_live_delivery_claim(): void
    {
        $ledger = new NotificationDeliveryLedger;
        $delivery = CanonicalIdentifier::generate();
        $actor = CanonicalIdentifier::generate();
        $this->expectException(InvalidArgumentException::class);

        DB::transaction(function () use ($ledger, $delivery, $actor): void {
            $ledger->materializePending($delivery, null, null, 'recipient-reference', 'account.security',
                'email', 'expired-begin-claim-key', CarbonImmutable::now()->addHour(), $actor,
                'materialize expired begin claim delivery');
            $ledger->claimPending($delivery, $actor, CarbonImmutable::now()->addMinute(),
                'create begin claim');
            $attempt = $ledger->prepareAttempt($delivery, 2, $actor, 'prepare begin claim attempt');
            DB::table('communication_notification_deliveries')->where('id', $delivery->value)
                ->update(['claimed_until' => CarbonImmutable::now()->subMinute()]);
            $ledger->beginAttempt($attempt, 1, $actor, 'reject expired begin claim');
        });
    }

    public function test_delivery_materialization_requires_the_processing_intent_binding(): void
    {
        $timing = new NotificationTimingLedger;
        $ledger = new NotificationDeliveryLedger;
        $occurrence = CanonicalIdentifier::generate();
        $intent = CanonicalIdentifier::generate();
        $policy = CanonicalIdentifier::generate();
        $delivery = CanonicalIdentifier::generate();
        $actor = CanonicalIdentifier::generate();
        DB::transaction(function () use ($timing, $ledger, $occurrence, $intent, $policy, $delivery, $actor): void {
            $timing->materializeOccurrence($occurrence, $policy, 'bound-schedule-key',
                CarbonImmutable::now()->subMinute(), CarbonImmutable::now()->addHour(), $actor,
                'materialize bound occurrence');
            $timing->claimOccurrence($occurrence, $actor, CarbonImmutable::now()->addMinute(),
                'claim bound occurrence');
            $timing->materializeIntent($intent, $occurrence, $policy, 'account.security',
                'bound-intent-key', $actor, 'materialize bound intent');
            $timing->claimIntent($intent, $actor, CarbonImmutable::now()->addMinute(),
                'claim bound intent');
            $ledger->materializePending($delivery, $occurrence, $policy, 'recipient-reference',
                'account.security', 'email', 'bound-delivery-key', CarbonImmutable::now()->addHour(),
                $actor, 'materialize bound delivery', $intent);
            self::assertSame($intent->value, DB::table('communication_notification_deliveries')
                ->where('id', $delivery->value)->value('source_intent_id'));
        });
    }

    public function test_bound_delivery_claim_requires_a_completed_source_intent(): void
    {
        $timing = new NotificationTimingLedger;
        $ledger = new NotificationDeliveryLedger;
        $occurrence = CanonicalIdentifier::generate();
        $intent = CanonicalIdentifier::generate();
        $policy = CanonicalIdentifier::generate();
        $delivery = CanonicalIdentifier::generate();
        $actor = CanonicalIdentifier::generate();
        $this->expectException(InvalidArgumentException::class);

        DB::transaction(function () use ($timing, $ledger, $occurrence, $intent, $policy, $delivery, $actor): void {
            $timing->materializeOccurrence($occurrence, $policy, 'claim-binding-schedule-key',
                CarbonImmutable::now()->subMinute(), CarbonImmutable::now()->addHour(), $actor,
                'materialize claim binding occurrence');
            $timing->claimOccurrence($occurrence, $actor, CarbonImmutable::now()->addMinute(),
                'claim claim binding occurrence');
            $timing->materializeIntent($intent, $occurrence, $policy, 'account.security',
                'claim-binding-intent-key', $actor, 'materialize claim binding intent');
            $timing->claimIntent($intent, $actor, CarbonImmutable::now()->addMinute(),
                'claim claim binding intent');
            $ledger->materializePending($delivery, $occurrence, $policy, 'recipient-reference',
                'account.security', 'email', 'claim-binding-delivery-key', CarbonImmutable::now()->addHour(),
                $actor, 'materialize claim binding delivery', $intent);
            self::assertSame(NotificationIntentState::Processing->value,
                DB::table('communication_notification_intents')->where('id', $intent->value)->value('state'));
            $ledger->claimPending($delivery, $actor, CarbonImmutable::now()->addMinute(),
                'reject incomplete source intent claim');
        });
    }

    public function test_delivery_materialization_rejects_a_mismatched_intent_purpose(): void
    {
        $timing = new NotificationTimingLedger;
        $ledger = new NotificationDeliveryLedger;
        $occurrence = CanonicalIdentifier::generate();
        $intent = CanonicalIdentifier::generate();
        $policy = CanonicalIdentifier::generate();
        $delivery = CanonicalIdentifier::generate();
        $actor = CanonicalIdentifier::generate();
        $this->expectException(InvalidArgumentException::class);

        DB::transaction(function () use ($timing, $ledger, $occurrence, $intent, $policy, $delivery, $actor): void {
            $timing->materializeOccurrence($occurrence, $policy, 'purpose-binding-schedule-key',
                CarbonImmutable::now()->subMinute(), CarbonImmutable::now()->addHour(), $actor,
                'materialize purpose binding occurrence');
            $timing->claimOccurrence($occurrence, $actor, CarbonImmutable::now()->addMinute(),
                'claim purpose binding occurrence');
            $timing->materializeIntent($intent, $occurrence, $policy, 'account.security',
                'purpose-binding-intent-key', $actor, 'materialize purpose binding intent');
            $timing->claimIntent($intent, $actor, CarbonImmutable::now()->addMinute(),
                'claim purpose binding intent');
            $ledger->materializePending($delivery, $occurrence, $policy, 'recipient-reference',
                'account.communication', 'email', 'purpose-binding-delivery-key', CarbonImmutable::now()->addHour(),
                $actor, 'reject mismatched intent purpose', $intent);
        });
    }

    public function test_pending_delivery_expires_only_after_its_validity_boundary(): void
    {
        $ledger = new NotificationDeliveryLedger;
        $delivery = CanonicalIdentifier::generate();
        $actor = CanonicalIdentifier::generate();
        $now = CarbonImmutable::now()->addMinute();

        DB::transaction(function () use ($ledger, $delivery, $actor, $now): void {
            $ledger->materializePending($delivery, null, null, 'recipient-reference', 'account.security',
                'email', 'expired-delivery-key', $now->subMinute(), $actor,
                'materialize expired delivery');
            self::assertSame(2, $ledger->expirePendingIfDue(
                $delivery, 1, $now, $actor, 'expire stale pending delivery',
            ));
            self::assertSame(NotificationDeliveryState::Expired->value,
                DB::table('communication_notification_deliveries')->where('id', $delivery->value)->value('state'));
            self::assertNull($ledger->expirePendingIfDue(
                $delivery, 2, $now, $actor, 'replay expired delivery',
            ));
        });
    }

    public function test_generic_delivery_transition_cannot_expire_before_its_validity_boundary(): void
    {
        $ledger = new NotificationDeliveryLedger;
        $delivery = CanonicalIdentifier::generate();
        $actor = CanonicalIdentifier::generate();
        $this->expectException(InvalidArgumentException::class);

        DB::transaction(function () use ($ledger, $delivery, $actor): void {
            $ledger->materializePending($delivery, null, null, 'recipient-reference', 'account.security',
                'email', 'early-expiry-transition-key', CarbonImmutable::now()->addHour(), $actor,
                'materialize early expiry transition delivery');
            $ledger->transitionDelivery($delivery, 1, NotificationDeliveryState::Expired,
                $actor, 'reject early expiry transition');
        });
    }

    public function test_pending_delivery_before_its_validity_boundary_remains_pending(): void
    {
        $ledger = new NotificationDeliveryLedger;
        $delivery = CanonicalIdentifier::generate();
        $actor = CanonicalIdentifier::generate();
        $now = CarbonImmutable::now();

        DB::transaction(function () use ($ledger, $delivery, $actor, $now): void {
            $ledger->materializePending($delivery, null, null, 'recipient-reference', 'account.security',
                'email', 'active-delivery-key', $now->addHour(), $actor,
                'materialize active delivery');
            self::assertNull($ledger->expirePendingIfDue(
                $delivery, 1, $now, $actor, 'retain active pending delivery',
            ));
            self::assertSame(NotificationDeliveryState::Pending->value,
                DB::table('communication_notification_deliveries')->where('id', $delivery->value)->value('state'));
        });
    }

    public function test_claim_rejects_a_pending_delivery_after_its_validity_boundary(): void
    {
        $ledger = new NotificationDeliveryLedger;
        $delivery = CanonicalIdentifier::generate();
        $actor = CanonicalIdentifier::generate();
        $this->expectException(InvalidArgumentException::class);

        DB::transaction(function () use ($ledger, $delivery, $actor): void {
            $ledger->materializePending($delivery, null, null, 'recipient-reference', 'account.security',
                'email', 'expired-claim-admission-key', CarbonImmutable::now()->subMinute(), $actor,
                'materialize expired claim admission delivery');
            $ledger->claimPending($delivery, $actor, CarbonImmutable::now()->addMinute(),
                'reject expired claim admission');
        });
    }

    public function test_prepare_attempt_rejects_a_claimed_delivery_after_its_validity_boundary(): void
    {
        $ledger = new NotificationDeliveryLedger;
        $delivery = CanonicalIdentifier::generate();
        $actor = CanonicalIdentifier::generate();
        $this->expectException(InvalidArgumentException::class);

        DB::transaction(function () use ($ledger, $delivery, $actor): void {
            $ledger->materializePending($delivery, null, null, 'recipient-reference', 'account.security',
                'email', 'expired-prepare-key', CarbonImmutable::now()->addHour(), $actor,
                'materialize expired prepare delivery');
            $ledger->claimPending($delivery, $actor, CarbonImmutable::now()->addMinute(),
                'claim prepare boundary delivery');
            DB::table('communication_notification_deliveries')->where('id', $delivery->value)
                ->update(['valid_until' => CarbonImmutable::now()->subMinute()]);
            $ledger->prepareAttempt($delivery, 2, $actor, 'reject expired prepare attempt');
        });
    }

    public function test_begin_attempt_rejects_a_prepared_delivery_after_its_validity_boundary(): void
    {
        $ledger = new NotificationDeliveryLedger;
        $delivery = CanonicalIdentifier::generate();
        $actor = CanonicalIdentifier::generate();
        $this->expectException(InvalidArgumentException::class);

        DB::transaction(function () use ($ledger, $delivery, $actor): void {
            $ledger->materializePending($delivery, null, null, 'recipient-reference', 'account.security',
                'email', 'expired-begin-key', CarbonImmutable::now()->addHour(), $actor,
                'materialize expired begin delivery');
            $ledger->claimPending($delivery, $actor, CarbonImmutable::now()->addMinute(),
                'claim begin boundary delivery');
            $attempt = $ledger->prepareAttempt($delivery, 2, $actor, 'prepare begin boundary attempt');
            DB::table('communication_notification_deliveries')->where('id', $delivery->value)
                ->update(['valid_until' => CarbonImmutable::now()->subMinute()]);
            $ledger->beginAttempt($attempt, 1, $actor, 'reject expired begin attempt');
        });
    }

    public function test_evidence_cannot_be_recorded_before_dispatch_begins(): void
    {
        $ledger = new NotificationDeliveryLedger;
        $delivery = CanonicalIdentifier::generate();
        $actor = CanonicalIdentifier::generate();
        $this->expectException(InvalidArgumentException::class);

        DB::transaction(function () use ($ledger, $delivery, $actor): void {
            $ledger->materializePending($delivery, null, null, 'recipient-reference', 'account.security',
                'email', 'pre-dispatch-evidence-key', CarbonImmutable::now()->addHour(), $actor,
                'materialize pre-dispatch evidence delivery');
            $ledger->claimPending($delivery, $actor, CarbonImmutable::now()->addMinute(),
                'claim pre-dispatch evidence delivery');
            $attempt = $ledger->prepareAttempt($delivery, 2, $actor, 'prepare pre-dispatch evidence attempt');
            $ledger->recordEvidence($attempt, NotificationDeliveryEvidenceType::DispatchSubmitted,
                'pre-dispatch-evidence', 'provider-message-pre-dispatch', CarbonImmutable::now(), $actor,
                'reject pre-dispatch evidence');
        });
    }

    public function test_terminal_outcome_cannot_close_without_matching_evidence(): void
    {
        $ledger = new NotificationDeliveryLedger;
        $delivery = CanonicalIdentifier::generate();
        $actor = CanonicalIdentifier::generate();
        $this->expectException(InvalidArgumentException::class);

        DB::transaction(function () use ($ledger, $delivery, $actor): void {
            $ledger->materializePending($delivery, null, null, 'recipient-reference', 'account.security',
                'email', 'missing-terminal-evidence-key', CarbonImmutable::now()->addHour(), $actor,
                'materialize missing terminal evidence delivery');
            $ledger->claimPending($delivery, $actor, CarbonImmutable::now()->addMinute(),
                'claim missing terminal evidence delivery');
            $attempt = $ledger->prepareAttempt($delivery, 2, $actor, 'prepare missing terminal evidence attempt');
            $ledger->beginAttempt($attempt, 1, $actor, 'begin missing terminal evidence attempt');
            $ledger->transitionAttempt($attempt, 2, NotificationDeliveryAttemptState::Closed,
                NotificationDeliveryAttemptOutcome::ConfirmedDelivered, $actor,
                'reject missing terminal evidence');
        });
    }

    public function test_delivery_cannot_enter_a_terminal_state_without_a_closed_attempt_and_matching_evidence(): void
    {
        $ledger = new NotificationDeliveryLedger;
        $delivery = CanonicalIdentifier::generate();
        $actor = CanonicalIdentifier::generate();
        $this->expectException(InvalidArgumentException::class);

        DB::transaction(function () use ($ledger, $delivery, $actor): void {
            $ledger->materializePending($delivery, null, null, 'recipient-reference', 'account.security',
                'email', 'missing-delivery-terminal-evidence-key', CarbonImmutable::now()->addHour(), $actor,
                'materialize missing delivery terminal evidence');
            $ledger->claimPending($delivery, $actor, CarbonImmutable::now()->addMinute(),
                'claim missing delivery terminal evidence');
            $ledger->transitionDelivery($delivery, 2, NotificationDeliveryState::Completed,
                $actor, 'reject direct delivery completion');
        });
    }

    public function test_provider_acceptance_without_delivery_confirmation_cannot_close_an_attempt(): void
    {
        $ledger = new NotificationDeliveryLedger;
        $delivery = CanonicalIdentifier::generate();
        $actor = CanonicalIdentifier::generate();
        $this->expectException(InvalidArgumentException::class);

        DB::transaction(function () use ($ledger, $delivery, $actor): void {
            $ledger->materializePending($delivery, null, null, 'recipient-reference', 'account.security',
                'email', 'provider-accepted-awaiting-evidence-key', CarbonImmutable::now()->addHour(), $actor,
                'materialize provider accepted delivery');
            $ledger->claimPending($delivery, $actor, CarbonImmutable::now()->addMinute(),
                'claim provider accepted delivery');
            $attempt = $ledger->prepareAttempt($delivery, 2, $actor, 'prepare provider accepted attempt');
            $ledger->beginAttempt($attempt, 1, $actor, 'begin provider accepted attempt');
            $ledger->recordEvidence($attempt, NotificationDeliveryEvidenceType::ProviderAccepted,
                'provider-accepted-evidence', 'provider-accepted-reference', CarbonImmutable::now(), $actor,
                'record provider acceptance');
            $ledger->transitionAttempt($attempt, 2, NotificationDeliveryAttemptState::Closed,
                NotificationDeliveryAttemptOutcome::AcceptedWithoutConfirmation, $actor,
                'reject premature provider accepted closure');
        });
    }

    public function test_generic_delivery_transition_cannot_requeue_an_active_attempt(): void
    {
        $ledger = new NotificationDeliveryLedger;
        $delivery = CanonicalIdentifier::generate();
        $actor = CanonicalIdentifier::generate();
        $this->expectException(InvalidArgumentException::class);

        DB::transaction(function () use ($ledger, $delivery, $actor): void {
            $ledger->materializePending($delivery, null, null, 'recipient-reference', 'account.security',
                'email', 'active-attempt-requeue-key', CarbonImmutable::now()->addHour(), $actor,
                'materialize active attempt requeue delivery');
            $ledger->claimPending($delivery, $actor, CarbonImmutable::now()->addMinute(),
                'claim active attempt requeue delivery');
            $attempt = $ledger->prepareAttempt($delivery, 2, $actor, 'prepare active attempt requeue attempt');
            $ledger->beginAttempt($attempt, 1, $actor, 'begin active attempt requeue attempt');
            $ledger->transitionDelivery($delivery, 2, NotificationDeliveryState::Pending,
                $actor, 'reject generic active attempt requeue');
        });
    }

    public function test_evidence_rejects_a_provider_reference_mismatch_within_one_attempt(): void
    {
        $ledger = new NotificationDeliveryLedger;
        $delivery = CanonicalIdentifier::generate();
        $actor = CanonicalIdentifier::generate();
        $this->expectException(InvalidArgumentException::class);

        DB::transaction(function () use ($ledger, $delivery, $actor): void {
            $ledger->materializePending($delivery, null, null, 'recipient-reference', 'account.security',
                'email', 'provider-reference-binding-key', CarbonImmutable::now()->addHour(), $actor,
                'materialize provider reference binding delivery');
            $ledger->claimPending($delivery, $actor, CarbonImmutable::now()->addMinute(),
                'claim provider reference binding delivery');
            $attempt = $ledger->prepareAttempt($delivery, 2, $actor,
                'prepare provider reference binding attempt');
            $ledger->beginAttempt($attempt, 1, $actor, 'begin provider reference binding attempt');
            $ledger->recordEvidence($attempt, NotificationDeliveryEvidenceType::ProviderAccepted,
                'provider-binding-accepted', 'provider-reference-a', CarbonImmutable::now(), $actor,
                'record provider binding acceptance');
            $ledger->recordEvidence($attempt, NotificationDeliveryEvidenceType::ConfirmedDelivered,
                'provider-binding-delivered', 'provider-reference-b', CarbonImmutable::now(), $actor,
                'reject mismatched provider binding');
        });
    }

    public function test_attempt_close_rejects_conflicting_terminal_evidence_without_reconciliation(): void
    {
        $ledger = new NotificationDeliveryLedger;
        $delivery = CanonicalIdentifier::generate();
        $actor = CanonicalIdentifier::generate();
        $this->expectException(InvalidArgumentException::class);

        DB::transaction(function () use ($ledger, $delivery, $actor): void {
            $ledger->materializePending($delivery, null, null, 'recipient-reference', 'account.security',
                'email', 'conflicting-close-key', CarbonImmutable::now()->addHour(), $actor,
                'materialize conflicting close delivery');
            $ledger->claimPending($delivery, $actor, CarbonImmutable::now()->addMinute(),
                'claim conflicting close delivery');
            $attempt = $ledger->prepareAttempt($delivery, 2, $actor, 'prepare conflicting close attempt');
            $ledger->beginAttempt($attempt, 1, $actor, 'begin conflicting close attempt');
            $ledger->recordEvidence($attempt, NotificationDeliveryEvidenceType::ConfirmedDelivered,
                'conflicting-close-delivered', 'conflicting-close-provider', CarbonImmutable::now(), $actor,
                'record conflicting close delivery');
            $ledger->recordEvidence($attempt, NotificationDeliveryEvidenceType::ConfirmedNonDelivery,
                'conflicting-close-non-delivery', 'conflicting-close-provider', CarbonImmutable::now(), $actor,
                'record conflicting close non-delivery');
            $ledger->transitionAttempt($attempt, 2, NotificationDeliveryAttemptState::Closed,
                NotificationDeliveryAttemptOutcome::ConfirmedDelivered, $actor,
                'reject conflicting terminal close');
        });
    }

    public function test_confirmed_evidence_reconciles_the_attempt_and_delivery_without_blind_retry(): void
    {
        $ledger = new NotificationDeliveryLedger;
        $delivery = CanonicalIdentifier::generate();
        $actor = CanonicalIdentifier::generate();
        DB::transaction(function () use ($ledger, $delivery, $actor): void {
            $ledger->materializePending($delivery, null, null, 'recipient-reference', 'account.security',
                'email', 'evidence-delivery-key', CarbonImmutable::now()->addHour(), $actor,
                'materialize evidence delivery');
            $ledger->claimPending($delivery, $actor, CarbonImmutable::now()->addMinute(),
                'claim evidence delivery');
            $attempt = $ledger->prepareAttempt($delivery, 2, $actor, 'prepare evidence attempt');
            $ledger->beginAttempt($attempt, 1, $actor, 'begin evidence attempt');
            $ledger->transitionDelivery($delivery, 2, NotificationDeliveryState::AwaitingEvidence,
                $actor, 'await delivery evidence');
            $ledger->transitionAttempt($attempt, 2, NotificationDeliveryAttemptState::AwaitingEvidence,
                null, $actor, 'await attempt evidence');
            $ledger->recordEvidence($attempt, NotificationDeliveryEvidenceType::ConfirmedDelivered,
                'provider-evidence-1', 'provider-message-1', CarbonImmutable::now(), $actor,
                'record confirmed delivery');
            $revisions = $ledger->reconcileAttemptEvidence($attempt, 3, 3, $actor,
                'reconcile confirmed delivery');
            self::assertSame(4, $revisions['attempt_revision']);
            self::assertSame(4, $revisions['delivery_revision']);
            self::assertSame(NotificationDeliveryAttemptState::Closed->value,
                DB::table('communication_notification_delivery_attempts')->where('id', $attempt->value)->value('state'));
            self::assertSame(NotificationDeliveryState::Completed->value,
                DB::table('communication_notification_deliveries')->where('id', $delivery->value)->value('state'));
        });
    }

    public function test_external_terminal_evidence_requires_an_exact_provider_reference(): void
    {
        $ledger = new NotificationDeliveryLedger;
        $delivery = CanonicalIdentifier::generate();
        $actor = CanonicalIdentifier::generate();
        $this->expectException(InvalidArgumentException::class);

        DB::transaction(function () use ($ledger, $delivery, $actor): void {
            $ledger->materializePending($delivery, null, null, 'recipient-reference', 'account.security',
                'email', 'provider-reference-required-key', CarbonImmutable::now()->addHour(), $actor,
                'materialize provider reference delivery');
            $ledger->claimPending($delivery, $actor, CarbonImmutable::now()->addMinute(),
                'claim provider reference delivery');
            $attempt = $ledger->prepareAttempt($delivery, 2, $actor, 'prepare provider reference attempt');
            $ledger->recordEvidence($attempt, NotificationDeliveryEvidenceType::ConfirmedDelivered,
                'provider-reference-required-evidence', null, CarbonImmutable::now(), $actor,
                'reject unbound provider evidence');
        });
    }

    public function test_late_evidence_appends_without_reopening_a_closed_attempt_or_delivery(): void
    {
        $ledger = new NotificationDeliveryLedger;
        $delivery = CanonicalIdentifier::generate();
        $actor = CanonicalIdentifier::generate();

        DB::transaction(function () use ($ledger, $delivery, $actor): void {
            $ledger->materializePending($delivery, null, null, 'recipient-reference', 'account.security',
                'email', 'late-evidence-key', CarbonImmutable::now()->addHour(), $actor,
                'materialize late evidence delivery');
            $ledger->claimPending($delivery, $actor, CarbonImmutable::now()->addMinute(),
                'claim late evidence delivery');
            $attempt = $ledger->prepareAttempt($delivery, 2, $actor, 'prepare late evidence attempt');
            $ledger->beginAttempt($attempt, 1, $actor, 'begin late evidence attempt');
            $ledger->recordEvidence($attempt, NotificationDeliveryEvidenceType::ConfirmedDelivered,
                'late-evidence-confirmed', 'provider-message-late', CarbonImmutable::now(), $actor,
                'record confirmed delivery before late evidence');
            $ledger->transitionAttempt($attempt, 2, NotificationDeliveryAttemptState::Closed,
                NotificationDeliveryAttemptOutcome::ConfirmedDelivered, $actor,
                'close late evidence attempt');
            $ledger->transitionDelivery($delivery, 2, NotificationDeliveryState::Completed, $actor,
                'complete late evidence delivery');

            $ledger->recordEvidence($attempt, NotificationDeliveryEvidenceType::ProviderAccepted,
                'late-evidence-accepted', 'provider-message-late', CarbonImmutable::now(), $actor,
                'append late provider acceptance evidence');

            self::assertSame(NotificationDeliveryAttemptState::Closed->value,
                DB::table('communication_notification_delivery_attempts')->where('id', $attempt->value)
                    ->value('state'));
            self::assertSame(NotificationDeliveryState::Completed->value,
                DB::table('communication_notification_deliveries')->where('id', $delivery->value)
                    ->value('state'));
            self::assertSame(2, DB::table('communication_notification_delivery_evidence')
                ->where('attempt_id', $attempt->value)->count());
        });
    }

    public function test_internal_persistence_evidence_cannot_be_bound_to_an_external_provider_reference(): void
    {
        $ledger = new NotificationDeliveryLedger;
        $delivery = CanonicalIdentifier::generate();
        $actor = CanonicalIdentifier::generate();
        $this->expectException(InvalidArgumentException::class);

        DB::transaction(function () use ($ledger, $delivery, $actor): void {
            $ledger->materializePending($delivery, null, null, 'recipient-reference', 'account.security',
                'email', 'internal-evidence-reference-key', CarbonImmutable::now()->addHour(), $actor,
                'materialize internal evidence delivery');
            $ledger->claimPending($delivery, $actor, CarbonImmutable::now()->addMinute(),
                'claim internal evidence delivery');
            $attempt = $ledger->prepareAttempt($delivery, 2, $actor, 'prepare internal evidence attempt');
            $ledger->recordEvidence($attempt, NotificationDeliveryEvidenceType::InternalPersistenceConfirmed,
                'internal-evidence-reference', 'unexpected-provider-reference', CarbonImmutable::now(), $actor,
                'reject provider-bound internal evidence');
        });
    }

    public function test_controlled_retry_requires_definite_rejection_evidence(): void
    {
        $ledger = new NotificationDeliveryLedger;
        $delivery = CanonicalIdentifier::generate();
        $actor = CanonicalIdentifier::generate();
        DB::transaction(function () use ($ledger, $delivery, $actor): void {
            $ledger->materializePending($delivery, null, null, 'recipient-reference', 'account.security',
                'email', 'retry-delivery-key', CarbonImmutable::now()->addHour(), $actor,
                'materialize retry delivery');
            $ledger->claimPending($delivery, $actor, CarbonImmutable::now()->addMinute(),
                'claim retry delivery');
            $attempt = $ledger->prepareAttempt($delivery, 2, $actor, 'prepare retry attempt');
            $ledger->beginAttempt($attempt, 1, $actor, 'begin retry attempt');
            $ledger->recordEvidence($attempt, NotificationDeliveryEvidenceType::ProviderRejected,
                'provider-rejection-1', 'provider-message-2', CarbonImmutable::now(), $actor,
                'record provider rejection');
            $ledger->transitionAttempt($attempt, 2, NotificationDeliveryAttemptState::Closed,
                NotificationDeliveryAttemptOutcome::ConfirmedRejected, $actor, 'close rejected attempt');
            self::assertSame(3, $ledger->requeueAfterDefiniteOutcome($delivery, 2, $actor,
                'requeue after confirmed rejection'));
            self::assertSame(NotificationDeliveryState::Pending->value,
                DB::table('communication_notification_deliveries')->where('id', $delivery->value)->value('state'));
        });
    }

    public function test_controlled_retry_expires_delivery_instead_of_requeueing_past_its_validity_boundary(): void
    {
        $ledger = new NotificationDeliveryLedger;
        $delivery = CanonicalIdentifier::generate();
        $actor = CanonicalIdentifier::generate();

        DB::transaction(function () use ($ledger, $delivery, $actor): void {
            $ledger->materializePending($delivery, null, null, 'recipient-reference', 'account.security',
                'email', 'expired-controlled-retry-key', CarbonImmutable::now()->addHour(), $actor,
                'materialize expired controlled retry delivery');
            $ledger->claimPending($delivery, $actor, CarbonImmutable::now()->addMinute(),
                'claim expired controlled retry delivery');
            $attempt = $ledger->prepareAttempt($delivery, 2, $actor, 'prepare expired controlled retry attempt');
            $ledger->beginAttempt($attempt, 1, $actor, 'begin expired controlled retry attempt');
            $ledger->recordEvidence($attempt, NotificationDeliveryEvidenceType::ProviderRejected,
                'expired-controlled-retry-rejection', 'provider-message-expired', CarbonImmutable::now(), $actor,
                'record expired controlled retry rejection');
            $ledger->transitionAttempt($attempt, 2, NotificationDeliveryAttemptState::Closed,
                NotificationDeliveryAttemptOutcome::ConfirmedRejected, $actor,
                'close expired controlled retry attempt');
            DB::table('communication_notification_deliveries')->where('id', $delivery->value)
                ->update(['valid_until' => CarbonImmutable::now()->subMinute()]);

            self::assertSame(3, $ledger->requeueAfterDefiniteOutcome($delivery, 2, $actor,
                'expire controlled retry after validity boundary'));
            self::assertSame(NotificationDeliveryState::Expired->value,
                DB::table('communication_notification_deliveries')->where('id', $delivery->value)->value('state'));
        });
    }

    public function test_controlled_retry_rejects_conflicting_terminal_evidence(): void
    {
        $ledger = new NotificationDeliveryLedger;
        $delivery = CanonicalIdentifier::generate();
        $actor = CanonicalIdentifier::generate();
        $this->expectException(InvalidArgumentException::class);
        DB::transaction(function () use ($ledger, $delivery, $actor): void {
            $ledger->materializePending($delivery, null, null, 'recipient-reference', 'account.security',
                'email', 'conflicting-retry-delivery-key', CarbonImmutable::now()->addHour(), $actor,
                'materialize conflicting retry delivery');
            $ledger->claimPending($delivery, $actor, CarbonImmutable::now()->addMinute(),
                'claim conflicting retry delivery');
            $attempt = $ledger->prepareAttempt($delivery, 2, $actor, 'prepare conflicting retry attempt');
            $ledger->beginAttempt($attempt, 1, $actor, 'begin conflicting retry attempt');
            $ledger->recordEvidence($attempt, NotificationDeliveryEvidenceType::ProviderRejected,
                'conflicting-retry-rejection', 'provider-message-conflict', CarbonImmutable::now(), $actor,
                'record rejection evidence');
            $ledger->recordEvidence($attempt, NotificationDeliveryEvidenceType::ConfirmedDelivered,
                'conflicting-retry-delivery', 'provider-message-conflict', CarbonImmutable::now(), $actor,
                'record conflicting delivery evidence');
            $ledger->transitionAttempt($attempt, 2, NotificationDeliveryAttemptState::Closed,
                NotificationDeliveryAttemptOutcome::ConfirmedRejected, $actor,
                'close conflicting retry attempt');
            $ledger->requeueAfterDefiniteOutcome($delivery, 2, $actor,
                'reject conflicting retry evidence');
        });
    }

    public function test_controlled_retry_rejects_not_dispatched_with_any_evidence(): void
    {
        $ledger = new NotificationDeliveryLedger;
        $delivery = CanonicalIdentifier::generate();
        $actor = CanonicalIdentifier::generate();
        $this->expectException(InvalidArgumentException::class);
        DB::transaction(function () use ($ledger, $delivery, $actor): void {
            $ledger->materializePending($delivery, null, null, 'recipient-reference', 'account.security',
                'email', 'not-dispatched-evidence-key', CarbonImmutable::now()->addHour(), $actor,
                'materialize not dispatched evidence delivery');
            $ledger->claimPending($delivery, $actor, CarbonImmutable::now()->addMinute(),
                'claim not dispatched evidence delivery');
            $attempt = $ledger->prepareAttempt($delivery, 2, $actor, 'prepare not dispatched evidence attempt');
            $ledger->transitionAttempt($attempt, 1, NotificationDeliveryAttemptState::Closed,
                NotificationDeliveryAttemptOutcome::NotDispatched, $actor,
                'close not dispatched evidence attempt');
            $ledger->recordEvidence($attempt, NotificationDeliveryEvidenceType::DispatchSubmitted,
                'unexpected-dispatch', 'provider-message-unexpected', CarbonImmutable::now(), $actor,
                'record unexpected dispatch evidence');
            $ledger->requeueAfterDefiniteOutcome($delivery, 2, $actor,
                'reject not dispatched evidence');
        });
    }

    public function test_attempt_route_binding_accepts_only_an_admitted_candidate_for_the_delivery_context(): void
    {
        $ledger = new NotificationDeliveryLedger;
        $delivery = CanonicalIdentifier::generate();
        $actor = CanonicalIdentifier::generate();
        $route = new ProviderRouteSelectionCandidate(
            CanonicalIdentifier::generate(), ProviderChannel::Email, 'account.security', 'main',
            CanonicalIdentifier::generate(), 1, 1, CanonicalIdentifier::generate(), 1,
            'credential.reference', 1, 'sender.reference',
        );
        DB::transaction(function () use ($ledger, $delivery, $actor, $route): void {
            $ledger->materializePending($delivery, null, null, 'recipient-reference', 'account.security',
                'email', 'route-delivery-key', CarbonImmutable::now()->addHour(), $actor,
                'materialize route delivery');
            $ledger->claimPending($delivery, $actor, CarbonImmutable::now()->addMinute(),
                'claim route delivery');
            $attempt = $ledger->prepareAttempt($delivery, 2, $actor, 'prepare admitted route attempt', $route);
            self::assertSame($route->route->value, DB::table('communication_notification_delivery_attempts')
                ->where('id', $attempt->value)->value('route_reference'));
            self::assertSame($route->contextKind, DB::table('communication_notification_delivery_attempts')
                ->where('id', $attempt->value)->value('route_context_kind'));
            self::assertSame($route->contextId->value, DB::table('communication_notification_delivery_attempts')
                ->where('id', $attempt->value)->value('route_context_id'));
            self::assertSame($route->connectionId?->value, DB::table('communication_notification_delivery_attempts')
                ->where('id', $attempt->value)->value('connection_reference'));
            self::assertSame($route->credentialReference, DB::table('communication_notification_delivery_attempts')
                ->where('id', $attempt->value)->value('credential_reference'));
            self::assertSame($route->senderIdentityReference, DB::table('communication_notification_delivery_attempts')
                ->where('id', $attempt->value)->value('sender_identity_reference'));
            $ledger->beginAttempt($attempt, 1, $actor, 'begin route snapshot attempt');
            $snapshot = $ledger->providerDispatchSnapshot($attempt, 2, 2, $actor);
            self::assertSame('notification-attempt.'.$attempt->value, $snapshot['attempt_reference']);
            self::assertSame($route->route->value, $snapshot['route_reference']);
            self::assertSame($route->routeVersion, $snapshot['route_version']);
            self::assertSame($route->connectionId?->value, $snapshot['connection_reference']);
            self::assertSame($route->credentialReference, $snapshot['credential_reference']);
            self::assertSame($route->credentialGeneration, $snapshot['credential_generation']);
        });
    }

    public function test_attempt_route_binding_is_immutable_after_preparation(): void
    {
        $ledger = new NotificationDeliveryLedger;
        $delivery = CanonicalIdentifier::generate();
        $actor = CanonicalIdentifier::generate();
        $route = new ProviderRouteSelectionCandidate(
            CanonicalIdentifier::generate(), ProviderChannel::Email, 'account.security', 'main',
            CanonicalIdentifier::generate(), 1, 1, CanonicalIdentifier::generate(), 1,
            'credential.reference', 1, 'sender.reference',
        );

        $this->expectException(QueryException::class);
        DB::transaction(function () use ($ledger, $delivery, $actor, $route): void {
            $ledger->materializePending($delivery, null, null, 'recipient-reference', 'account.security',
                'email', 'immutable-route-binding-key', CarbonImmutable::now()->addHour(), $actor,
                'materialize immutable route binding');
            $ledger->claimPending($delivery, $actor, CarbonImmutable::now()->addMinute(),
                'claim immutable route binding');
            $attempt = $ledger->prepareAttempt($delivery, 2, $actor,
                'prepare immutable route binding', $route);
            DB::table('communication_notification_delivery_attempts')->where('id', $attempt->value)
                ->update(['credential_reference' => 'credential.replaced']);
        });
    }

    public function test_provider_email_evidence_binds_to_exact_attempt_and_replays_idempotently(): void
    {
        $ledger = new NotificationDeliveryLedger;
        $delivery = CanonicalIdentifier::generate();
        $actor = CanonicalIdentifier::generate();
        $observedAt = CarbonImmutable::now();

        DB::transaction(function () use ($ledger, $delivery, $actor, $observedAt): void {
            $ledger->materializePending($delivery, null, null, 'recipient-reference', 'account.security',
                'email', 'provider-email-evidence-key', CarbonImmutable::now()->addHour(), $actor,
                'materialize provider evidence delivery');
            $ledger->claimPending($delivery, $actor, CarbonImmutable::now()->addMinute(),
                'claim provider evidence delivery');
            $attempt = $ledger->prepareAttempt($delivery, 2, $actor,
                'prepare provider evidence attempt');
            $ledger->beginAttempt($attempt, 1, $actor, 'begin provider evidence attempt');
            $result = new ProviderEmailEvidenceResult(
                'notification-attempt.'.$attempt->value,
                ProviderEmailEvidenceState::ConfirmedDelivered,
                'provider-delivery-reference',
            );

            self::assertSame($attempt->value, $ledger->recordProviderEmailEvidence(
                $result, $observedAt, $actor, 'record provider email evidence')->value);
            $ledger->recordProviderEmailEvidence($result, $observedAt, $actor,
                'replay provider email evidence');

            self::assertSame(1, DB::table('communication_notification_delivery_evidence')
                ->where('attempt_id', $attempt->value)->count());
            self::assertSame(NotificationDeliveryEvidenceType::ConfirmedDelivered->value,
                DB::table('communication_notification_delivery_evidence')->where('attempt_id', $attempt->value)
                    ->value('evidence_type'));
            self::assertSame('provider-delivery-reference',
                DB::table('communication_notification_delivery_evidence')->where('attempt_id', $attempt->value)
                    ->value('provider_reference'));
        });
    }

    public function test_provider_email_submission_advances_to_evidence_without_claiming_delivery(): void
    {
        $ledger = new NotificationDeliveryLedger;
        $delivery = CanonicalIdentifier::generate();
        $actor = CanonicalIdentifier::generate();
        $observedAt = CarbonImmutable::now();

        DB::transaction(function () use ($ledger, $delivery, $actor, $observedAt): void {
            $ledger->materializePending($delivery, null, null, 'recipient-reference', 'account.security',
                'email', 'provider-submission-accepted-key', CarbonImmutable::now()->addHour(), $actor,
                'materialize provider submission delivery');
            $ledger->claimPending($delivery, $actor, CarbonImmutable::now()->addMinute(),
                'claim provider submission delivery');
            $attempt = $ledger->prepareAttempt($delivery, 2, $actor, 'prepare provider submission attempt');
            $ledger->beginAttempt($attempt, 1, $actor, 'begin provider submission attempt');
            $result = new ProviderEmailSubmissionResult(
                ProviderEmailSubmissionState::AcceptedWithoutDeliveryConfirmation, 202,
            );

            self::assertSame($attempt->value, $ledger->recordProviderEmailSubmission(
                'notification-attempt.'.$attempt->value, $result, $observedAt, $actor,
                'record provider submission',
            )->value);
            $ledger->recordProviderEmailSubmission(
                'notification-attempt.'.$attempt->value, $result, $observedAt, $actor,
                'replay provider submission',
            );

            self::assertSame(NotificationDeliveryAttemptState::AwaitingEvidence->value,
                DB::table('communication_notification_delivery_attempts')->where('id', $attempt->value)->value('state'));
            self::assertSame(NotificationDeliveryAttemptOutcome::AcceptedWithoutConfirmation->value,
                DB::table('communication_notification_delivery_attempts')->where('id', $attempt->value)->value('outcome'));
            self::assertSame(NotificationDeliveryState::AwaitingEvidence->value,
                DB::table('communication_notification_deliveries')->where('id', $delivery->value)->value('state'));
            self::assertSame(1, DB::table('communication_notification_delivery_evidence')
                ->where('attempt_id', $attempt->value)->count());
            self::assertSame(NotificationDeliveryEvidenceType::DispatchSubmitted->value,
                DB::table('communication_notification_delivery_evidence')->where('attempt_id', $attempt->value)
                    ->value('evidence_type'));
        });
    }

    public function test_provider_email_rejection_closes_the_attempt_without_provider_reference(): void
    {
        $ledger = new NotificationDeliveryLedger;
        $delivery = CanonicalIdentifier::generate();
        $actor = CanonicalIdentifier::generate();
        $observedAt = CarbonImmutable::now();

        DB::transaction(function () use ($ledger, $delivery, $actor, $observedAt): void {
            $ledger->materializePending($delivery, null, null, 'recipient-reference', 'account.security',
                'email', 'provider-submission-rejected-key', CarbonImmutable::now()->addHour(), $actor,
                'materialize rejected submission delivery');
            $ledger->claimPending($delivery, $actor, CarbonImmutable::now()->addMinute(),
                'claim rejected submission delivery');
            $attempt = $ledger->prepareAttempt($delivery, 2, $actor, 'prepare rejected submission attempt');
            $ledger->beginAttempt($attempt, 1, $actor, 'begin rejected submission attempt');
            $result = new ProviderEmailSubmissionResult(ProviderEmailSubmissionState::Rejected, 422);

            $ledger->recordProviderEmailSubmission(
                'notification-attempt.'.$attempt->value, $result, $observedAt, $actor,
                'record rejected provider submission',
            );
            $ledger->recordProviderEmailSubmission(
                'notification-attempt.'.$attempt->value, $result, $observedAt, $actor,
                'replay rejected provider submission',
            );

            self::assertSame(NotificationDeliveryAttemptState::Closed->value,
                DB::table('communication_notification_delivery_attempts')->where('id', $attempt->value)->value('state'));
            self::assertSame(NotificationDeliveryAttemptOutcome::ConfirmedRejected->value,
                DB::table('communication_notification_delivery_attempts')->where('id', $attempt->value)->value('outcome'));
            self::assertSame(NotificationDeliveryState::Failed->value,
                DB::table('communication_notification_deliveries')->where('id', $delivery->value)->value('state'));
            self::assertSame(NotificationDeliveryEvidenceType::SubmissionRejected->value,
                DB::table('communication_notification_delivery_evidence')->where('attempt_id', $attempt->value)
                    ->value('evidence_type'));
            self::assertNull(DB::table('communication_notification_delivery_evidence')->where('attempt_id', $attempt->value)
                ->value('provider_reference'));
        });
    }

    public function test_conflicting_terminal_evidence_does_not_select_a_winner(): void
    {
        $ledger = new NotificationDeliveryLedger;
        $delivery = CanonicalIdentifier::generate();
        $actor = CanonicalIdentifier::generate();
        $this->expectException(InvalidArgumentException::class);
        DB::transaction(function () use ($ledger, $delivery, $actor): void {
            $ledger->materializePending($delivery, null, null, 'recipient-reference', 'account.security',
                'email', 'conflict-delivery-key', CarbonImmutable::now()->addHour(), $actor,
                'materialize conflict delivery');
            $ledger->claimPending($delivery, $actor, CarbonImmutable::now()->addMinute(),
                'claim conflict delivery');
            $attempt = $ledger->prepareAttempt($delivery, 2, $actor, 'prepare conflict attempt');
            $ledger->beginAttempt($attempt, 1, $actor, 'begin conflict attempt');
            $ledger->transitionDelivery($delivery, 2, NotificationDeliveryState::AwaitingEvidence,
                $actor, 'await conflict evidence');
            $ledger->transitionAttempt($attempt, 2, NotificationDeliveryAttemptState::AwaitingEvidence,
                null, $actor, 'await conflict attempt evidence');
            $ledger->recordEvidence($attempt, NotificationDeliveryEvidenceType::ConfirmedDelivered,
                'conflict-delivered', 'provider-message-3', CarbonImmutable::now(), $actor,
                'record delivered conflict evidence');
            $ledger->recordEvidence($attempt, NotificationDeliveryEvidenceType::ConfirmedNonDelivery,
                'conflict-non-delivery', 'provider-message-3', CarbonImmutable::now(), $actor,
                'record non-delivery conflict evidence');
            $ledger->reconcileAttemptEvidence($attempt, 3, 3, $actor,
                'reconcile conflicting evidence');
        });
    }

    public function test_expired_claim_releases_only_a_prepared_attempt(): void
    {
        $ledger = new NotificationDeliveryLedger;
        $delivery = CanonicalIdentifier::generate();
        $worker = CanonicalIdentifier::generate();
        DB::transaction(function () use ($ledger, $delivery, $worker): void {
            $ledger->materializePending($delivery, null, null, 'recipient-reference', 'account.security',
                'email', 'expired-claim-key', CarbonImmutable::now()->addHour(), $worker,
                'materialize expired claim');
            $ledger->claimPending($delivery, $worker, CarbonImmutable::now()->addMinute(),
                'claim expired delivery');
            $attempt = $ledger->prepareAttempt($delivery, 2, $worker, 'prepare expired attempt');
            DB::table('communication_notification_deliveries')->where('id', $delivery->value)
                ->update(['claimed_until' => CarbonImmutable::now()->subMinute()]);
            self::assertSame(3, $ledger->releaseExpiredClaim($delivery, 2, $worker,
                'release expired prepared claim'));
            self::assertSame(NotificationDeliveryState::Pending->value,
                DB::table('communication_notification_deliveries')->where('id', $delivery->value)->value('state'));
            self::assertSame(NotificationDeliveryAttemptState::Cancelled->value,
                DB::table('communication_notification_delivery_attempts')->where('id', $attempt->value)->value('state'));
        });
    }

    public function test_expired_claim_with_dispatching_attempt_remains_blocked(): void
    {
        $ledger = new NotificationDeliveryLedger;
        $delivery = CanonicalIdentifier::generate();
        $worker = CanonicalIdentifier::generate();
        $this->expectException(InvalidArgumentException::class);
        DB::transaction(function () use ($ledger, $delivery, $worker): void {
            $ledger->materializePending($delivery, null, null, 'recipient-reference', 'account.security',
                'email', 'uncertain-expired-claim-key', CarbonImmutable::now()->addHour(), $worker,
                'materialize uncertain claim');
            $ledger->claimPending($delivery, $worker, CarbonImmutable::now()->subMinute(),
                'claim uncertain delivery');
            $attempt = $ledger->prepareAttempt($delivery, 2, $worker, 'prepare uncertain attempt');
            $ledger->beginAttempt($attempt, 1, $worker, 'begin uncertain attempt');
            $ledger->releaseExpiredClaim($delivery, 2, $worker, 'release uncertain claim');
        });
    }

    public function test_expired_claim_cannot_be_released_by_a_different_worker(): void
    {
        $ledger = new NotificationDeliveryLedger;
        $delivery = CanonicalIdentifier::generate();
        $claimingWorker = CanonicalIdentifier::generate();
        $differentWorker = CanonicalIdentifier::generate();
        $this->expectException(InvalidArgumentException::class);

        DB::transaction(function () use ($ledger, $delivery, $claimingWorker, $differentWorker): void {
            $ledger->materializePending($delivery, null, null, 'recipient-reference', 'account.security',
                'email', 'wrong-worker-expired-claim-key', CarbonImmutable::now()->addHour(), $claimingWorker,
                'materialize wrong-worker expired claim');
            $ledger->claimPending($delivery, $claimingWorker, CarbonImmutable::now()->subMinute(),
                'claim wrong-worker expired delivery');
            $ledger->releaseExpiredClaim($delivery, 2, $differentWorker,
                'reject wrong-worker expired claim release');
        });
    }

    public function test_expired_claim_does_not_requeue_a_delivery_past_its_validity_boundary(): void
    {
        $ledger = new NotificationDeliveryLedger;
        $delivery = CanonicalIdentifier::generate();
        $worker = CanonicalIdentifier::generate();

        DB::transaction(function () use ($ledger, $delivery, $worker): void {
            $ledger->materializePending($delivery, null, null, 'recipient-reference', 'account.security',
                'email', 'expired-claim-validity-key', CarbonImmutable::now()->addHour(), $worker,
                'materialize expired claim validity delivery');
            $ledger->claimPending($delivery, $worker, CarbonImmutable::now()->addMinute(),
                'claim expired validity delivery');
            $attempt = $ledger->prepareAttempt($delivery, 2, $worker, 'prepare expired validity attempt');
            DB::table('communication_notification_deliveries')->where('id', $delivery->value)
                ->update(['valid_until' => CarbonImmutable::now()->subMinute(),
                    'claimed_until' => CarbonImmutable::now()->subMinute()]);

            self::assertSame(3, $ledger->releaseExpiredClaim($delivery, 2, $worker,
                'expire delivery after claim lease recovery'));
            self::assertSame(NotificationDeliveryState::Expired->value,
                DB::table('communication_notification_deliveries')->where('id', $delivery->value)->value('state'));
            self::assertSame(NotificationDeliveryAttemptState::Cancelled->value,
                DB::table('communication_notification_delivery_attempts')->where('id', $attempt->value)->value('state'));
        });
    }

    public function test_expiry_and_transition_reject_stale_delivery_revisions(): void
    {
        $ledger = new NotificationDeliveryLedger;
        $delivery = CanonicalIdentifier::generate();
        $actor = CanonicalIdentifier::generate();

        DB::transaction(function () use ($ledger, $delivery, $actor): void {
            $ledger->materializePending($delivery, null, null, 'recipient-reference', 'account.security',
                'email', 'stale-revision-boundary-key', CarbonImmutable::now()->addHour(), $actor,
                'materialize stale revision boundary');

            try {
                $ledger->expirePendingIfDue($delivery, 2, CarbonImmutable::now()->addHour(), $actor,
                    'reject stale expiry revision');
                self::fail('A stale expiry revision was accepted.');
            } catch (InvalidArgumentException $exception) {
                self::assertSame('Notification delivery is unavailable or stale.', $exception->getMessage());
            }

            try {
                $ledger->transitionDelivery($delivery, 2, NotificationDeliveryState::Processing, $actor,
                    'reject stale transition revision');
                self::fail('A stale delivery transition revision was accepted.');
            } catch (InvalidArgumentException $exception) {
                self::assertSame('Notification delivery is unavailable or stale.', $exception->getMessage());
            }
        });
    }

    public function test_provider_dispatch_snapshot_rejects_missing_and_stale_bindings(): void
    {
        $ledger = new NotificationDeliveryLedger;
        $actor = CanonicalIdentifier::generate();

        DB::transaction(function () use ($ledger, $actor): void {
            try {
                $ledger->providerDispatchSnapshot(CanonicalIdentifier::generate(), 1, 1, $actor);
                self::fail('A missing provider dispatch Attempt was accepted.');
            } catch (InvalidArgumentException $exception) {
                self::assertSame('Notification provider dispatch Attempt is unavailable.', $exception->getMessage());
            }

            $delivery = CanonicalIdentifier::generate();
            $route = new ProviderRouteSelectionCandidate(
                CanonicalIdentifier::generate(), ProviderChannel::Email, 'account.security', 'main',
                CanonicalIdentifier::generate(), 1, 1, CanonicalIdentifier::generate(), 1,
                'credential.reference', 1, 'sender.reference',
            );
            $ledger->materializePending($delivery, null, null, 'recipient-reference', 'account.security',
                'email', 'dispatch-binding-boundary-key', CarbonImmutable::now()->addHour(), $actor,
                'materialize dispatch binding boundary');
            $ledger->claimPending($delivery, $actor, CarbonImmutable::now()->addMinute(),
                'claim dispatch binding boundary');
            $attempt = $ledger->prepareAttempt($delivery, 2, $actor, 'prepare dispatch binding boundary', $route);
            $ledger->beginAttempt($attempt, 1, $actor, 'begin dispatch binding boundary');

            try {
                $ledger->providerDispatchSnapshot($attempt, 1, 2, $actor);
                self::fail('A stale provider dispatch binding was accepted.');
            } catch (InvalidArgumentException $exception) {
                self::assertSame('Notification provider dispatch binding is unavailable or stale.', $exception->getMessage());
            }
        });
    }

    public function test_provider_evidence_snapshot_rejects_missing_and_non_evidence_bindings(): void
    {
        $ledger = new NotificationDeliveryLedger;
        $delivery = CanonicalIdentifier::generate();
        $actor = CanonicalIdentifier::generate();
        $route = new ProviderRouteSelectionCandidate(
            CanonicalIdentifier::generate(), ProviderChannel::Email, 'account.security', 'main',
            CanonicalIdentifier::generate(), 1, 1, CanonicalIdentifier::generate(), 1,
            'credential.reference', 1, 'sender.reference',
        );

        DB::transaction(function () use ($ledger, $delivery, $actor, $route): void {
            try {
                $ledger->providerEvidenceSnapshot(CanonicalIdentifier::generate());
                self::fail('A missing provider evidence Attempt was accepted.');
            } catch (InvalidArgumentException $exception) {
                self::assertSame('Notification provider evidence Attempt is unavailable.', $exception->getMessage());
            }

            $ledger->materializePending($delivery, null, null, 'recipient-reference', 'account.security',
                'email', 'evidence-binding-boundary-key', CarbonImmutable::now()->addHour(), $actor,
                'materialize evidence binding boundary');
            $ledger->claimPending($delivery, $actor, CarbonImmutable::now()->addMinute(),
                'claim evidence binding boundary');
            $attempt = $ledger->prepareAttempt($delivery, 2, $actor, 'prepare evidence binding boundary', $route);
            $ledger->beginAttempt($attempt, 1, $actor, 'begin evidence binding boundary');

            try {
                $ledger->providerEvidenceSnapshot($attempt);
                self::fail('A dispatching provider evidence binding was accepted.');
            } catch (InvalidArgumentException $exception) {
                self::assertSame('Notification provider evidence Attempt is unavailable or stale.', $exception->getMessage());
            }

            $ledger->transitionDelivery($delivery, 2, NotificationDeliveryState::AwaitingEvidence, $actor,
                'await evidence binding boundary');
            $ledger->transitionAttempt($attempt, 2, NotificationDeliveryAttemptState::AwaitingEvidence, null,
                $actor, 'await evidence attempt binding boundary');
            self::assertSame('notification-attempt.'.$attempt->value,
                $ledger->providerEvidenceSnapshot($attempt)['attempt_reference']);
        });
    }

    public function test_provider_email_submission_unknown_outcome_remains_awaiting_evidence(): void
    {
        $ledger = new NotificationDeliveryLedger;
        $delivery = CanonicalIdentifier::generate();
        $actor = CanonicalIdentifier::generate();

        DB::transaction(function () use ($ledger, $delivery, $actor): void {
            $ledger->materializePending($delivery, null, null, 'recipient-reference', 'account.security',
                'email', 'unknown-submission-boundary-key', CarbonImmutable::now()->addHour(), $actor,
                'materialize unknown submission boundary');
            $ledger->claimPending($delivery, $actor, CarbonImmutable::now()->addMinute(),
                'claim unknown submission boundary');
            $attempt = $ledger->prepareAttempt($delivery, 2, $actor, 'prepare unknown submission boundary');
            $ledger->beginAttempt($attempt, 1, $actor, 'begin unknown submission boundary');
            $reference = 'notification-attempt.'.$attempt->value;
            $result = new ProviderEmailSubmissionResult(ProviderEmailSubmissionState::OutcomeUnknown, 503);

            self::assertSame($attempt->value, $ledger->recordProviderEmailSubmission(
                $reference, $result, CarbonImmutable::now(), $actor, 'record unknown submission boundary',
            )->value);
            self::assertSame(NotificationDeliveryAttemptState::AwaitingEvidence->value,
                DB::table('communication_notification_delivery_attempts')->where('id', $attempt->value)->value('state'));
            self::assertNull(
                DB::table('communication_notification_delivery_attempts')->where('id', $attempt->value)->value('outcome'));
            self::assertSame(NotificationDeliveryState::AwaitingEvidence->value,
                DB::table('communication_notification_deliveries')->where('id', $delivery->value)->value('state'));
            self::assertSame(NotificationDeliveryEvidenceType::OutcomeUnknown->value,
                DB::table('communication_notification_delivery_evidence')->where('attempt_id', $attempt->value)
                    ->value('evidence_type'));
        });
    }

    public function test_provider_email_evidence_unknown_and_conflicting_states_are_recorded(): void
    {
        $ledger = new NotificationDeliveryLedger;
        $delivery = CanonicalIdentifier::generate();
        $actor = CanonicalIdentifier::generate();

        DB::transaction(function () use ($ledger, $delivery, $actor): void {
            $ledger->materializePending($delivery, null, null, 'recipient-reference', 'account.security',
                'email', 'unknown-evidence-boundary-key', CarbonImmutable::now()->addHour(), $actor,
                'materialize unknown evidence boundary');
            $ledger->claimPending($delivery, $actor, CarbonImmutable::now()->addMinute(),
                'claim unknown evidence boundary');
            $attempt = $ledger->prepareAttempt($delivery, 2, $actor, 'prepare unknown evidence boundary');
            $ledger->beginAttempt($attempt, 1, $actor, 'begin unknown evidence boundary');
            $ledger->transitionDelivery($delivery, 2, NotificationDeliveryState::AwaitingEvidence, $actor,
                'await unknown evidence boundary');
            $ledger->transitionAttempt($attempt, 2, NotificationDeliveryAttemptState::AwaitingEvidence, null,
                $actor, 'await unknown evidence attempt boundary');
            $reference = 'notification-attempt.'.$attempt->value;

            $ledger->recordProviderEmailEvidence(
                new ProviderEmailEvidenceResult($reference, ProviderEmailEvidenceState::OutcomeUnknown),
                CarbonImmutable::now(), $actor, 'record unknown evidence boundary',
            );
            $ledger->recordProviderEmailEvidence(
                new ProviderEmailEvidenceResult($reference, ProviderEmailEvidenceState::ConflictingEvidence),
                CarbonImmutable::now()->addSecond(), $actor, 'record conflicting evidence boundary',
            );

            self::assertSame(2, DB::table('communication_notification_delivery_evidence')
                ->where('attempt_id', $attempt->value)->count());
            self::assertSame(1, DB::table('communication_notification_delivery_evidence')
                ->where('attempt_id', $attempt->value)->where('evidence_type', NotificationDeliveryEvidenceType::OutcomeUnknown->value)->count());
            self::assertSame(1, DB::table('communication_notification_delivery_evidence')
                ->where('attempt_id', $attempt->value)->where('evidence_type', NotificationDeliveryEvidenceType::Conflicting->value)->count());
        });
    }

    public function test_provider_result_entry_points_reject_invalid_attempt_references(): void
    {
        $ledger = new NotificationDeliveryLedger;
        $actor = CanonicalIdentifier::generate();

        DB::transaction(function () use ($ledger, $actor): void {
            try {
                $ledger->recordProviderEmailEvidence(
                    new ProviderEmailEvidenceResult('missing-attempt-reference', ProviderEmailEvidenceState::OutcomeUnknown),
                    CarbonImmutable::now(), $actor, 'reject missing evidence attempt',
                );
                self::fail('A provider evidence result without a persisted Attempt was accepted.');
            } catch (InvalidArgumentException $exception) {
                self::assertSame('Notification provider evidence attempt is unavailable.', $exception->getMessage());
            }

            try {
                $ledger->recordProviderEmailSubmission(
                    'invalid attempt reference',
                    new ProviderEmailSubmissionResult(ProviderEmailSubmissionState::OutcomeUnknown),
                    CarbonImmutable::now(), $actor, 'reject invalid submission reference',
                );
                self::fail('An invalid provider submission reference was accepted.');
            } catch (InvalidArgumentException $exception) {
                self::assertSame('Notification provider submission attempt is unavailable.', $exception->getMessage());
            }

            try {
                $ledger->recordProviderEmailSubmission(
                    'missing-attempt-reference',
                    new ProviderEmailSubmissionResult(ProviderEmailSubmissionState::OutcomeUnknown),
                    CarbonImmutable::now(), $actor, 'reject missing submission attempt',
                );
                self::fail('A provider submission result without a persisted Attempt was accepted.');
            } catch (InvalidArgumentException $exception) {
                self::assertSame('Notification provider submission attempt is unavailable.', $exception->getMessage());
            }
        });
    }

    public function test_evidence_replay_with_changed_observation_is_rejected(): void
    {
        $ledger = new NotificationDeliveryLedger;
        $delivery = CanonicalIdentifier::generate();
        $actor = CanonicalIdentifier::generate();

        DB::transaction(function () use ($ledger, $delivery, $actor): void {
            $ledger->materializePending($delivery, null, null, 'recipient-reference', 'account.security',
                'email', 'evidence-replay-boundary-key', CarbonImmutable::now()->addHour(), $actor,
                'materialize evidence replay boundary');
            $ledger->claimPending($delivery, $actor, CarbonImmutable::now()->addMinute(),
                'claim evidence replay boundary');
            $attempt = $ledger->prepareAttempt($delivery, 2, $actor, 'prepare evidence replay boundary');
            $ledger->beginAttempt($attempt, 1, $actor, 'begin evidence replay boundary');
            $observedAt = CarbonImmutable::now();
            $ledger->recordEvidence($attempt, NotificationDeliveryEvidenceType::ProviderAccepted,
                'evidence-replay-reference', 'evidence-replay-provider', $observedAt, $actor,
                'record evidence replay boundary');

            try {
                $ledger->recordEvidence($attempt, NotificationDeliveryEvidenceType::ProviderAccepted,
                    'evidence-replay-reference', 'evidence-replay-provider', $observedAt->addMinute(), $actor,
                    'reject changed evidence replay');
                self::fail('A changed notification evidence replay was accepted.');
            } catch (InvalidArgumentException $exception) {
                self::assertSame('Notification delivery evidence replay conflicts.', $exception->getMessage());
            }
        });
    }

    public function test_not_dispatched_outcome_cannot_close_an_attempt_after_dispatch_started(): void
    {
        $ledger = new NotificationDeliveryLedger;
        $delivery = CanonicalIdentifier::generate();
        $actor = CanonicalIdentifier::generate();

        DB::transaction(function () use ($ledger, $delivery, $actor): void {
            $ledger->materializePending($delivery, null, null, 'recipient-reference', 'account.security',
                'email', 'not-dispatched-after-start-key', CarbonImmutable::now()->addHour(), $actor,
                'materialize not dispatched after start');
            $ledger->claimPending($delivery, $actor, CarbonImmutable::now()->addMinute(),
                'claim not dispatched after start');
            $attempt = $ledger->prepareAttempt($delivery, 2, $actor, 'prepare not dispatched after start');
            $ledger->beginAttempt($attempt, 1, $actor, 'begin not dispatched after start');

            try {
                $ledger->transitionAttempt($attempt, 2, NotificationDeliveryAttemptState::Closed,
                    NotificationDeliveryAttemptOutcome::NotDispatched, $actor,
                    'reject not dispatched after start');
                self::fail('A dispatching Attempt was closed as not dispatched.');
            } catch (InvalidArgumentException $exception) {
                self::assertSame('Not-dispatched outcome requires a prepared attempt.', $exception->getMessage());
            }
        });
    }

    public function test_reconciliation_requires_terminal_evidence_and_exact_revisions(): void
    {
        $ledger = new NotificationDeliveryLedger;
        $delivery = CanonicalIdentifier::generate();
        $actor = CanonicalIdentifier::generate();

        DB::transaction(function () use ($ledger, $delivery, $actor): void {
            $ledger->materializePending($delivery, null, null, 'recipient-reference', 'account.security',
                'email', 'reconciliation-boundary-key', CarbonImmutable::now()->addHour(), $actor,
                'materialize reconciliation boundary');
            $ledger->claimPending($delivery, $actor, CarbonImmutable::now()->addMinute(),
                'claim reconciliation boundary');
            $attempt = $ledger->prepareAttempt($delivery, 2, $actor, 'prepare reconciliation boundary');
            $ledger->beginAttempt($attempt, 1, $actor, 'begin reconciliation boundary');
            $ledger->transitionDelivery($delivery, 2, NotificationDeliveryState::AwaitingEvidence, $actor,
                'await reconciliation boundary');
            $ledger->transitionAttempt($attempt, 2, NotificationDeliveryAttemptState::AwaitingEvidence, null,
                $actor, 'await reconciliation attempt boundary');

            try {
                $ledger->reconcileAttemptEvidence($attempt, 3, 3, $actor,
                    'reject reconciliation without terminal evidence');
                self::fail('Reconciliation accepted without terminal evidence.');
            } catch (InvalidArgumentException $exception) {
                self::assertSame('Notification delivery evidence does not establish a terminal outcome.', $exception->getMessage());
            }

            try {
                $ledger->reconcileAttemptEvidence($attempt, 3, 2, $actor,
                    'reject stale reconciliation delivery revision');
                self::fail('Reconciliation accepted a stale delivery revision.');
            } catch (InvalidArgumentException $exception) {
                self::assertSame('Notification delivery is unavailable or stale for reconciliation.', $exception->getMessage());
            }
        });
    }
}

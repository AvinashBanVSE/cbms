<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Communication\NotificationDeliveryLedger;
use App\Application\Communication\NotificationDeliveryState;
use App\Application\Communication\NotificationIntentState;
use App\Application\Communication\NotificationScheduleOccurrenceState;
use App\Application\Communication\NotificationTimingLedger;
use App\Application\Communication\NotificationWorkerClaimCoordinator;
use App\Shared\Identity\CanonicalIdentifier;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\TestCase;

final class NotificationWorkerClaimCoordinatorTest extends TestCase
{
    use DatabaseTransactions;

    public function test_occurrence_and_intent_are_claimed_as_one_exact_work_binding(): void
    {
        $coordinator = new NotificationWorkerClaimCoordinator(new NotificationTimingLedger, new NotificationDeliveryLedger);
        $occurrence = CanonicalIdentifier::generate();
        $intent = CanonicalIdentifier::generate();
        $policy = CanonicalIdentifier::generate();
        $worker = CanonicalIdentifier::generate();
        DB::transaction(function () use ($coordinator, $occurrence, $intent, $policy, $worker): void {
            DB::table('communication_notification_schedule_occurrences')->insert([
                'id' => $occurrence->value, 'policy_version_id' => $policy->value,
                'idempotency_key' => 'coordinator-schedule-key',
                'scheduled_for' => CarbonImmutable::now()->subMinute(),
                'eligible_from' => CarbonImmutable::now()->subMinute(),
                'valid_until' => CarbonImmutable::now()->addHour(), 'state' => 'pending', 'revision' => 1,
                'actor_reference' => $worker->value, 'reason' => 'coordinator schedule',
                'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('communication_notification_intents')->insert([
                'id' => $intent->value, 'occurrence_id' => $occurrence->value,
                'policy_version_id' => $policy->value, 'purpose' => 'account.security',
                'idempotency_key' => 'coordinator-intent-key', 'state' => 'pending', 'revision' => 1,
                'actor_reference' => $worker->value, 'reason' => 'coordinator intent',
                'created_at' => now(), 'updated_at' => now(),
            ]);
            self::assertSame(['occurrence_revision' => 2, 'intent_revision' => 2],
                $coordinator->claimOccurrenceAndIntent($occurrence, $intent, $worker,
                    CarbonImmutable::now()->addMinute(), CarbonImmutable::now()->addMinute(),
                    'claim exact occurrence intent work'));
        });
    }

    public function test_delivery_claim_requires_a_completed_matching_intent(): void
    {
        $coordinator = new NotificationWorkerClaimCoordinator(new NotificationTimingLedger, new NotificationDeliveryLedger);
        $delivery = CanonicalIdentifier::generate();
        $worker = CanonicalIdentifier::generate();
        $this->expectException(InvalidArgumentException::class);
        DB::transaction(function () use ($coordinator, $delivery, $worker): void {
            $occurrence = CanonicalIdentifier::generate();
            $intent = CanonicalIdentifier::generate();
            $policy = CanonicalIdentifier::generate();
            DB::table('communication_notification_schedule_occurrences')->insert([
                'id' => $occurrence->value, 'policy_version_id' => $policy->value,
                'idempotency_key' => 'coordinator-invalid-schedule',
                'scheduled_for' => CarbonImmutable::now()->subMinute(),
                'eligible_from' => CarbonImmutable::now()->subMinute(),
                'valid_until' => CarbonImmutable::now()->addHour(), 'state' => 'pending', 'revision' => 1,
                'actor_reference' => $worker->value, 'reason' => 'coordinator invalid schedule',
                'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('communication_notification_intents')->insert([
                'id' => $intent->value, 'occurrence_id' => $occurrence->value,
                'policy_version_id' => $policy->value, 'purpose' => 'account.security',
                'idempotency_key' => 'coordinator-invalid-intent', 'state' => 'pending', 'revision' => 1,
                'actor_reference' => $worker->value, 'reason' => 'coordinator invalid intent',
                'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('communication_notification_deliveries')->insert([
                'id' => $delivery->value, 'source_occurrence_id' => $occurrence->value,
                'policy_version_id' => $policy->value,
                'source_intent_id' => $intent->value,
                'recipient_reference' => 'recipient-reference', 'purpose' => 'account.security', 'channel' => 'email',
                'state' => 'pending', 'idempotency_key' => 'coordinator-delivery-key', 'revision' => 1,
                'actor_reference' => $worker->value, 'reason' => 'coordinator delivery',
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $coordinator->claimDeliveryForCompletedIntent($delivery, $worker,
                CarbonImmutable::now()->addMinute(), 'claim incomplete intent delivery');
        });
    }

    public function test_expired_occurrence_and_intent_claims_are_released_together(): void
    {
        $coordinator = new NotificationWorkerClaimCoordinator(new NotificationTimingLedger, new NotificationDeliveryLedger);
        $occurrence = CanonicalIdentifier::generate();
        $intent = CanonicalIdentifier::generate();
        $policy = CanonicalIdentifier::generate();
        $worker = CanonicalIdentifier::generate();
        $actor = CanonicalIdentifier::generate();

        DB::transaction(function () use ($coordinator, $occurrence, $intent, $policy, $worker, $actor): void {
            DB::table('communication_notification_schedule_occurrences')->insert([
                'id' => $occurrence->value, 'policy_version_id' => $policy->value,
                'idempotency_key' => 'coordinator-expired-schedule-key',
                'scheduled_for' => CarbonImmutable::now()->subMinute(),
                'eligible_from' => CarbonImmutable::now()->subMinute(),
                'valid_until' => CarbonImmutable::now()->addHour(), 'state' => 'processing', 'revision' => 2,
                'claimed_by' => $worker->value, 'claimed_until' => CarbonImmutable::now()->subMinute(),
                'actor_reference' => $worker->value, 'reason' => 'coordinator expired schedule',
                'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('communication_notification_intents')->insert([
                'id' => $intent->value, 'occurrence_id' => $occurrence->value,
                'policy_version_id' => $policy->value, 'purpose' => 'account.security',
                'idempotency_key' => 'coordinator-expired-intent-key', 'state' => 'processing', 'revision' => 2,
                'claimed_by' => $worker->value, 'claimed_until' => CarbonImmutable::now()->subMinute(),
                'actor_reference' => $worker->value, 'reason' => 'coordinator expired intent',
                'created_at' => now(), 'updated_at' => now(),
            ]);

            self::assertSame(['occurrence_revision' => 3, 'intent_revision' => 3],
                $coordinator->releaseExpiredOccurrenceAndIntent(
                    $occurrence, 2, $intent, 2, $actor, 'recover expired notification claims',
                ));
            self::assertSame('pending', DB::table('communication_notification_schedule_occurrences')
                ->where('id', $occurrence->value)->value('state'));
            self::assertSame('pending', DB::table('communication_notification_intents')
                ->where('id', $intent->value)->value('state'));
        });
    }

    public function test_expired_claim_recovery_does_not_split_occurrence_and_intent(): void
    {
        $coordinator = new NotificationWorkerClaimCoordinator(new NotificationTimingLedger, new NotificationDeliveryLedger);
        $occurrence = CanonicalIdentifier::generate();
        $intent = CanonicalIdentifier::generate();
        $policy = CanonicalIdentifier::generate();
        $worker = CanonicalIdentifier::generate();
        $actor = CanonicalIdentifier::generate();

        $this->expectException(InvalidArgumentException::class);
        DB::transaction(function () use ($coordinator, $occurrence, $intent, $policy, $worker, $actor): void {
            DB::table('communication_notification_schedule_occurrences')->insert([
                'id' => $occurrence->value, 'policy_version_id' => $policy->value,
                'idempotency_key' => 'coordinator-split-schedule-key',
                'scheduled_for' => CarbonImmutable::now()->subMinute(),
                'eligible_from' => CarbonImmutable::now()->subMinute(),
                'valid_until' => CarbonImmutable::now()->addHour(), 'state' => 'processing', 'revision' => 2,
                'claimed_by' => $worker->value, 'claimed_until' => CarbonImmutable::now()->subMinute(),
                'actor_reference' => $worker->value, 'reason' => 'coordinator split schedule',
                'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('communication_notification_intents')->insert([
                'id' => $intent->value, 'occurrence_id' => $occurrence->value,
                'policy_version_id' => $policy->value, 'purpose' => 'account.security',
                'idempotency_key' => 'coordinator-split-intent-key', 'state' => 'processing', 'revision' => 2,
                'claimed_by' => $worker->value, 'claimed_until' => CarbonImmutable::now()->addMinute(),
                'actor_reference' => $worker->value, 'reason' => 'coordinator split intent',
                'created_at' => now(), 'updated_at' => now(),
            ]);

            $coordinator->releaseExpiredOccurrenceAndIntent(
                $occurrence, 2, $intent, 2, $actor, 'reject split notification recovery',
            );
        });
    }

    public function test_expired_claim_recovery_rejects_different_workers_for_the_pair(): void
    {
        $coordinator = new NotificationWorkerClaimCoordinator(new NotificationTimingLedger, new NotificationDeliveryLedger);
        $occurrence = CanonicalIdentifier::generate();
        $intent = CanonicalIdentifier::generate();
        $policy = CanonicalIdentifier::generate();
        $occurrenceWorker = CanonicalIdentifier::generate();
        $intentWorker = CanonicalIdentifier::generate();
        $actor = CanonicalIdentifier::generate();

        $this->expectException(InvalidArgumentException::class);
        DB::transaction(function () use (
            $coordinator, $occurrence, $intent, $policy, $occurrenceWorker, $intentWorker, $actor,
        ): void {
            DB::table('communication_notification_schedule_occurrences')->insert([
                'id' => $occurrence->value, 'policy_version_id' => $policy->value,
                'idempotency_key' => 'coordinator-mismatched-worker-schedule-key',
                'scheduled_for' => CarbonImmutable::now()->subMinute(),
                'eligible_from' => CarbonImmutable::now()->subMinute(),
                'valid_until' => CarbonImmutable::now()->addHour(), 'state' => 'processing', 'revision' => 2,
                'claimed_by' => $occurrenceWorker->value, 'claimed_until' => CarbonImmutable::now()->subMinute(),
                'actor_reference' => $occurrenceWorker->value, 'reason' => 'mismatched occurrence worker',
                'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('communication_notification_intents')->insert([
                'id' => $intent->value, 'occurrence_id' => $occurrence->value,
                'policy_version_id' => $policy->value, 'purpose' => 'account.security',
                'idempotency_key' => 'coordinator-mismatched-worker-intent-key', 'state' => 'processing', 'revision' => 2,
                'claimed_by' => $intentWorker->value, 'claimed_until' => CarbonImmutable::now()->subMinute(),
                'actor_reference' => $intentWorker->value, 'reason' => 'mismatched intent worker',
                'created_at' => now(), 'updated_at' => now(),
            ]);

            $coordinator->releaseExpiredOccurrenceAndIntent(
                $occurrence, 2, $intent, 2, $actor, 'reject mismatched notification workers',
            );
        });
    }

    public function test_expire_pending_occurrence_and_intent_together_at_validity_boundary(): void
    {
        $timing = new NotificationTimingLedger;
        $coordinator = new NotificationWorkerClaimCoordinator($timing, new NotificationDeliveryLedger);
        $occurrence = CanonicalIdentifier::generate();
        $intent = CanonicalIdentifier::generate();
        $policy = CanonicalIdentifier::generate();
        $actor = CanonicalIdentifier::generate();
        $now = CarbonImmutable::now()->addMinute();

        DB::transaction(function () use ($timing, $coordinator, $occurrence, $intent, $policy, $actor, $now): void {
            $timing->materializeOccurrence(
                $occurrence, $policy, 'coordinator-expiry-schedule-key', $now->subHours(2),
                $now->addHour(), $actor, 'materialize coordinator expiry occurrence',
            );
            self::assertSame(2, $timing->claimOccurrence(
                $occurrence, $actor, $now->addMinute(), 'claim coordinator expiry occurrence',
            ));
            $timing->materializeIntent(
                $intent, $occurrence, $policy, 'account.security', 'coordinator-expiry-intent-key',
                $actor, 'materialize coordinator expiry intent',
            );
            DB::table('communication_notification_schedule_occurrences')->where('id', $occurrence->value)
                ->update(['claimed_until' => CarbonImmutable::now()->subMinute(),
                    'valid_until' => $now->subMinute()]);
            self::assertSame(3, $timing->releaseExpiredOccurrence(
                $occurrence, 2, $actor, 'release coordinator expiry occurrence',
            ));

            $result = $coordinator->expirePendingOccurrenceAndIntentIfDue(
                $occurrence, 3, $intent, 1, $now, $actor, 'expire coordinator notification pair',
            );

            self::assertSame(['occurrence_revision' => 4, 'intent_revision' => 2], $result);
            self::assertSame(NotificationScheduleOccurrenceState::Expired->value,
                DB::table('communication_notification_schedule_occurrences')->where('id', $occurrence->value)
                    ->value('state'));
            self::assertSame(NotificationIntentState::Expired->value,
                DB::table('communication_notification_intents')->where('id', $intent->value)->value('state'));
        });
    }

    public function test_coordinator_expires_a_pending_delivery_at_its_validity_boundary(): void
    {
        $deliveries = new NotificationDeliveryLedger;
        $coordinator = new NotificationWorkerClaimCoordinator(new NotificationTimingLedger, $deliveries);
        $delivery = CanonicalIdentifier::generate();
        $actor = CanonicalIdentifier::generate();
        $now = CarbonImmutable::now()->addMinute();

        DB::transaction(function () use ($coordinator, $deliveries, $delivery, $actor, $now): void {
            $deliveries->materializePending($delivery, null, null, 'recipient-reference', 'account.security',
                'email', 'coordinator-delivery-expiry-key', $now->subMinute(), $actor,
                'materialize coordinator delivery expiry');
            self::assertSame(2, $coordinator->expirePendingDeliveryIfDue(
                $delivery, 1, $now, $actor, 'expire coordinator delivery',
            ));
            self::assertSame(NotificationDeliveryState::Expired->value,
                DB::table('communication_notification_deliveries')->where('id', $delivery->value)->value('state'));
        });
    }

    public function test_prepares_and_begins_an_attempt_only_for_the_live_delivery_claim(): void
    {
        $coordinator = new NotificationWorkerClaimCoordinator(new NotificationTimingLedger, new NotificationDeliveryLedger);
        $delivery = CanonicalIdentifier::generate();
        $occurrence = CanonicalIdentifier::generate();
        $intent = CanonicalIdentifier::generate();
        $policy = CanonicalIdentifier::generate();
        $worker = CanonicalIdentifier::generate();
        $actor = CanonicalIdentifier::generate();

        DB::transaction(function () use ($coordinator, $delivery, $occurrence, $intent, $policy, $worker, $actor): void {
            DB::table('communication_notification_schedule_occurrences')->insert([
                'id' => $occurrence->value, 'policy_version_id' => $policy->value,
                'idempotency_key' => 'coordinator-attempt-schedule-key',
                'scheduled_for' => CarbonImmutable::now()->subMinute(),
                'eligible_from' => CarbonImmutable::now()->subMinute(),
                'valid_until' => CarbonImmutable::now()->addHour(), 'state' => 'completed', 'revision' => 1,
                'actor_reference' => $actor->value, 'reason' => 'coordinator attempt schedule',
                'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('communication_notification_intents')->insert([
                'id' => $intent->value, 'occurrence_id' => $occurrence->value,
                'policy_version_id' => $policy->value, 'purpose' => 'account.security',
                'idempotency_key' => 'coordinator-attempt-intent-key', 'state' => 'completed', 'revision' => 1,
                'actor_reference' => $actor->value, 'reason' => 'coordinator attempt intent',
                'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('communication_notification_deliveries')->insert([
                'id' => $delivery->value, 'source_occurrence_id' => $occurrence->value,
                'policy_version_id' => $policy->value, 'source_intent_id' => $intent->value,
                'recipient_reference' => 'recipient-reference', 'purpose' => 'account.security', 'channel' => 'email',
                'state' => 'pending', 'idempotency_key' => 'coordinator-attempt-delivery-key', 'revision' => 1,
                'suppression_reason' => null, 'claimed_by' => null, 'claimed_until' => null,
                'actor_reference' => $actor->value, 'reason' => 'coordinator attempt delivery',
                'valid_until' => CarbonImmutable::now()->addHour(), 'created_at' => now(), 'updated_at' => now(),
            ]);

            $deliveryRevision = $coordinator->claimDeliveryForCompletedIntent(
                $delivery, $worker, CarbonImmutable::now()->addMinute(), 'claim live attempt delivery',
            );
            $attempt = $coordinator->prepareClaimedAttempt(
                $delivery, $deliveryRevision, $worker, $actor, 'prepare live worker attempt',
            );
            self::assertSame(2, $coordinator->beginClaimedAttempt(
                $attempt, 1, $deliveryRevision, $worker, $actor, 'begin live worker attempt',
            ));
            self::assertSame('dispatching', DB::table('communication_notification_delivery_attempts')
                ->where('id', $attempt->value)->value('state'));
        });
    }

    public function test_begin_claimed_attempt_rejects_a_stale_delivery_revision(): void
    {
        $coordinator = new NotificationWorkerClaimCoordinator(new NotificationTimingLedger, new NotificationDeliveryLedger);
        $delivery = CanonicalIdentifier::generate();
        $occurrence = CanonicalIdentifier::generate();
        $intent = CanonicalIdentifier::generate();
        $policy = CanonicalIdentifier::generate();
        $worker = CanonicalIdentifier::generate();
        $actor = CanonicalIdentifier::generate();

        $this->expectException(InvalidArgumentException::class);
        DB::transaction(function () use ($coordinator, $delivery, $occurrence, $intent, $policy, $worker, $actor): void {
            DB::table('communication_notification_schedule_occurrences')->insert([
                'id' => $occurrence->value, 'policy_version_id' => $policy->value,
                'idempotency_key' => 'coordinator-stale-begin-schedule-key',
                'scheduled_for' => CarbonImmutable::now()->subMinute(),
                'eligible_from' => CarbonImmutable::now()->subMinute(),
                'valid_until' => CarbonImmutable::now()->addHour(), 'state' => 'completed', 'revision' => 1,
                'actor_reference' => $actor->value, 'reason' => 'stale begin schedule',
                'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('communication_notification_intents')->insert([
                'id' => $intent->value, 'occurrence_id' => $occurrence->value,
                'policy_version_id' => $policy->value, 'purpose' => 'account.security',
                'idempotency_key' => 'coordinator-stale-begin-intent-key', 'state' => 'completed', 'revision' => 1,
                'actor_reference' => $actor->value, 'reason' => 'stale begin intent',
                'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('communication_notification_deliveries')->insert([
                'id' => $delivery->value, 'source_occurrence_id' => $occurrence->value,
                'policy_version_id' => $policy->value, 'source_intent_id' => $intent->value,
                'recipient_reference' => 'recipient-reference', 'purpose' => 'account.security', 'channel' => 'email',
                'state' => 'pending', 'idempotency_key' => 'coordinator-stale-begin-delivery-key', 'revision' => 1,
                'suppression_reason' => null, 'claimed_by' => null, 'claimed_until' => null,
                'actor_reference' => $actor->value, 'reason' => 'stale begin delivery',
                'valid_until' => CarbonImmutable::now()->addHour(), 'created_at' => now(), 'updated_at' => now(),
            ]);

            $deliveryRevision = $coordinator->claimDeliveryForCompletedIntent(
                $delivery, $worker, CarbonImmutable::now()->addMinute(), 'claim stale begin delivery',
            );
            $attempt = $coordinator->prepareClaimedAttempt(
                $delivery, $deliveryRevision, $worker, $actor, 'prepare stale begin attempt',
            );
            DB::table('communication_notification_deliveries')->where('id', $delivery->value)->update([
                'revision' => $deliveryRevision + 1,
            ]);

            $coordinator->beginClaimedAttempt(
                $attempt, 1, $deliveryRevision, $worker, $actor, 'reject stale begin attempt',
            );
        });
    }

    public function test_attempt_preparation_rejects_a_worker_that_does_not_hold_the_delivery_claim(): void
    {
        $coordinator = new NotificationWorkerClaimCoordinator(new NotificationTimingLedger, new NotificationDeliveryLedger);
        $delivery = CanonicalIdentifier::generate();
        $occurrence = CanonicalIdentifier::generate();
        $intent = CanonicalIdentifier::generate();
        $policy = CanonicalIdentifier::generate();
        $worker = CanonicalIdentifier::generate();
        $otherWorker = CanonicalIdentifier::generate();
        $actor = CanonicalIdentifier::generate();

        $this->expectException(InvalidArgumentException::class);
        DB::transaction(function () use ($coordinator, $delivery, $occurrence, $intent, $policy, $worker, $otherWorker, $actor): void {
            DB::table('communication_notification_schedule_occurrences')->insert([
                'id' => $occurrence->value, 'policy_version_id' => $policy->value,
                'idempotency_key' => 'coordinator-attempt-owner-schedule-key',
                'scheduled_for' => CarbonImmutable::now()->subMinute(),
                'eligible_from' => CarbonImmutable::now()->subMinute(),
                'valid_until' => CarbonImmutable::now()->addHour(), 'state' => 'completed', 'revision' => 1,
                'actor_reference' => $actor->value, 'reason' => 'coordinator attempt owner schedule',
                'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('communication_notification_intents')->insert([
                'id' => $intent->value, 'occurrence_id' => $occurrence->value,
                'policy_version_id' => $policy->value, 'purpose' => 'account.security',
                'idempotency_key' => 'coordinator-attempt-owner-intent-key', 'state' => 'completed', 'revision' => 1,
                'actor_reference' => $actor->value, 'reason' => 'coordinator attempt owner intent',
                'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('communication_notification_deliveries')->insert([
                'id' => $delivery->value, 'source_occurrence_id' => $occurrence->value,
                'policy_version_id' => $policy->value, 'source_intent_id' => $intent->value,
                'recipient_reference' => 'recipient-reference', 'purpose' => 'account.security', 'channel' => 'email',
                'state' => 'pending', 'idempotency_key' => 'coordinator-attempt-owner-delivery-key', 'revision' => 1,
                'suppression_reason' => null, 'claimed_by' => null, 'claimed_until' => null,
                'actor_reference' => $actor->value, 'reason' => 'coordinator attempt owner delivery',
                'valid_until' => CarbonImmutable::now()->addHour(), 'created_at' => now(), 'updated_at' => now(),
            ]);

            $deliveryRevision = $coordinator->claimDeliveryForCompletedIntent(
                $delivery, $worker, CarbonImmutable::now()->addMinute(), 'claim owner attempt delivery',
            );
            $coordinator->prepareClaimedAttempt(
                $delivery, $deliveryRevision, $otherWorker, $actor, 'reject foreign worker attempt',
            );
        });
    }
}

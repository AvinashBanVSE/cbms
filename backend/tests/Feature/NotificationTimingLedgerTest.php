<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Communication\NotificationIntentState;
use App\Application\Communication\NotificationScheduleOccurrenceState;
use App\Application\Communication\NotificationTimingLedger;
use App\Shared\Identity\CanonicalIdentifier;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\TestCase;

final class NotificationTimingLedgerTest extends TestCase
{
    use DatabaseTransactions;

    public function test_due_occurrence_and_intent_are_materialized_claimed_and_transitioned_once(): void
    {
        $ledger = new NotificationTimingLedger;
        $occurrence = CanonicalIdentifier::generate();
        $intent = CanonicalIdentifier::generate();
        $policy = CanonicalIdentifier::generate();
        $worker = CanonicalIdentifier::generate();
        DB::transaction(function () use ($ledger, $occurrence, $intent, $policy, $worker): void {
            $scheduledFor = CarbonImmutable::now()->subMinute();
            $validUntil = CarbonImmutable::now()->addHour();
            $ledger->materializeOccurrence($occurrence, $policy, 'schedule-key-1',
                $scheduledFor, $validUntil, $worker,
                'materialize schedule occurrence');
            $ledger->materializeOccurrence($occurrence, $policy, 'schedule-key-1',
                $scheduledFor, $validUntil, $worker,
                'replay schedule occurrence');
            self::assertSame(2, $ledger->claimOccurrence($occurrence, $worker,
                CarbonImmutable::now()->addMinute(), 'claim schedule occurrence'));
            $ledger->materializeIntent($intent, $occurrence, $policy, 'account.security',
                'intent-key-1', $worker, 'materialize notification intent');
            self::assertSame(2, $ledger->claimIntent($intent, $worker,
                CarbonImmutable::now()->addMinute(), 'claim notification intent'));
            self::assertSame(3, $ledger->transitionIntent($intent, 2,
                NotificationIntentState::Completed, $worker, 'complete notification intent'));
            self::assertSame(3, $ledger->transitionOccurrence($occurrence, 2,
                NotificationScheduleOccurrenceState::Completed, $worker, 'complete schedule occurrence'));
            self::assertSame(1, DB::table('communication_notification_schedule_occurrences')
                ->where('id', $occurrence->value)->count());
            self::assertSame(1, DB::table('communication_notification_intents')
                ->where('id', $intent->value)->count());
        });
    }

    public function test_occurrence_replay_rejects_a_changed_schedule_boundary(): void
    {
        $ledger = new NotificationTimingLedger;
        $occurrence = CanonicalIdentifier::generate();
        $policy = CanonicalIdentifier::generate();
        $actor = CanonicalIdentifier::generate();
        $this->expectException(InvalidArgumentException::class);

        DB::transaction(function () use ($ledger, $occurrence, $policy, $actor): void {
            $scheduledFor = CarbonImmutable::now()->addMinute();
            $validUntil = CarbonImmutable::now()->addHour();
            $ledger->materializeOccurrence($occurrence, $policy, 'schedule-boundary-key',
                $scheduledFor, $validUntil, $actor, 'materialize schedule boundary');
            $ledger->materializeOccurrence($occurrence, $policy, 'schedule-boundary-key',
                $scheduledFor->addMinute(), $validUntil, $actor, 'reject changed schedule boundary');
        });
    }

    public function test_future_occurrence_and_terminal_lifecycle_are_rejected(): void
    {
        self::assertFalse(NotificationScheduleOccurrenceState::Completed
            ->allowsTransitionTo(NotificationScheduleOccurrenceState::Pending));
        self::assertFalse(NotificationIntentState::Suppressed
            ->allowsTransitionTo(NotificationIntentState::Processing));
        $ledger = new NotificationTimingLedger;
        $occurrence = CanonicalIdentifier::generate();
        $policy = CanonicalIdentifier::generate();
        $worker = CanonicalIdentifier::generate();
        $this->expectException(InvalidArgumentException::class);
        DB::transaction(function () use ($ledger, $occurrence, $policy, $worker): void {
            $ledger->materializeOccurrence($occurrence, $policy, 'future-schedule-key',
                CarbonImmutable::now()->addHour(), CarbonImmutable::now()->addHours(2), $worker,
                'materialize future occurrence');
            $ledger->claimOccurrence($occurrence, $worker,
                CarbonImmutable::now()->addMinute(), 'claim future occurrence');
        });
    }

    public function test_pending_occurrence_with_residual_claim_metadata_cannot_be_claimed(): void
    {
        $ledger = new NotificationTimingLedger;
        $occurrence = CanonicalIdentifier::generate();
        $policy = CanonicalIdentifier::generate();
        $actor = CanonicalIdentifier::generate();
        $staleWorker = CanonicalIdentifier::generate();
        $this->expectException(InvalidArgumentException::class);

        DB::transaction(function () use ($ledger, $occurrence, $policy, $actor, $staleWorker): void {
            $ledger->materializeOccurrence($occurrence, $policy, 'residual-occurrence-claim-key',
                CarbonImmutable::now()->subMinute(), CarbonImmutable::now()->addHour(), $actor,
                'materialize residual claim occurrence');
            DB::table('communication_notification_schedule_occurrences')->where('id', $occurrence->value)
                ->update(['claimed_by' => $staleWorker->value, 'claimed_until' => CarbonImmutable::now()->addMinute()]);
            $ledger->claimOccurrence($occurrence, $actor, CarbonImmutable::now()->addMinute(),
                'reject residual occurrence claim');
        });
    }

    public function test_pending_intent_with_residual_claim_metadata_cannot_be_claimed(): void
    {
        $ledger = new NotificationTimingLedger;
        $occurrence = CanonicalIdentifier::generate();
        $intent = CanonicalIdentifier::generate();
        $policy = CanonicalIdentifier::generate();
        $worker = CanonicalIdentifier::generate();
        $staleWorker = CanonicalIdentifier::generate();
        $this->expectException(InvalidArgumentException::class);

        DB::transaction(function () use ($ledger, $occurrence, $intent, $policy, $worker, $staleWorker): void {
            $ledger->materializeOccurrence($occurrence, $policy, 'residual-intent-claim-occurrence-key',
                CarbonImmutable::now()->subMinute(), CarbonImmutable::now()->addHour(), $worker,
                'materialize residual intent occurrence');
            $ledger->claimOccurrence($occurrence, $worker, CarbonImmutable::now()->addMinute(),
                'claim residual intent occurrence');
            $ledger->materializeIntent($intent, $occurrence, $policy, 'account.security',
                'residual-intent-claim-key', $worker, 'materialize residual intent');
            DB::table('communication_notification_intents')->where('id', $intent->value)->update([
                'claimed_by' => $staleWorker->value, 'claimed_until' => CarbonImmutable::now()->addMinute(),
            ]);
            $ledger->claimIntent($intent, $worker, CarbonImmutable::now()->addMinute(),
                'reject residual intent claim');
        });
    }

    public function test_generic_occurrence_transition_cannot_start_processing_without_claim_guards(): void
    {
        $ledger = new NotificationTimingLedger;
        $occurrence = CanonicalIdentifier::generate();
        $policy = CanonicalIdentifier::generate();
        $actor = CanonicalIdentifier::generate();
        $this->expectException(InvalidArgumentException::class);

        DB::transaction(function () use ($ledger, $occurrence, $policy, $actor): void {
            $ledger->materializeOccurrence($occurrence, $policy, 'generic-occurrence-processing-key',
                CarbonImmutable::now()->subMinute(), CarbonImmutable::now()->addHour(), $actor,
                'materialize generic occurrence processing');
            $ledger->transitionOccurrence($occurrence, 1, NotificationScheduleOccurrenceState::Processing,
                $actor, 'reject unguarded occurrence processing');
        });
    }

    public function test_generic_intent_transition_cannot_start_processing_without_claim_guards(): void
    {
        $ledger = new NotificationTimingLedger;
        $occurrence = CanonicalIdentifier::generate();
        $intent = CanonicalIdentifier::generate();
        $policy = CanonicalIdentifier::generate();
        $actor = CanonicalIdentifier::generate();
        $this->expectException(InvalidArgumentException::class);

        DB::transaction(function () use ($ledger, $occurrence, $intent, $policy, $actor): void {
            $ledger->materializeOccurrence($occurrence, $policy, 'generic-intent-processing-occurrence-key',
                CarbonImmutable::now()->subMinute(), CarbonImmutable::now()->addHour(), $actor,
                'materialize generic intent processing occurrence');
            $ledger->claimOccurrence($occurrence, $actor, CarbonImmutable::now()->addMinute(),
                'claim generic intent processing occurrence');
            $ledger->materializeIntent($intent, $occurrence, $policy, 'account.security',
                'generic-intent-processing-key', $actor, 'materialize generic intent processing');
            $ledger->transitionIntent($intent, 1, NotificationIntentState::Processing,
                $actor, 'reject unguarded intent processing');
        });
    }

    public function test_generic_occurrence_transition_cannot_requeue_a_processing_claim(): void
    {
        $ledger = new NotificationTimingLedger;
        $occurrence = CanonicalIdentifier::generate();
        $policy = CanonicalIdentifier::generate();
        $worker = CanonicalIdentifier::generate();
        $this->expectException(InvalidArgumentException::class);

        DB::transaction(function () use ($ledger, $occurrence, $policy, $worker): void {
            $ledger->materializeOccurrence($occurrence, $policy, 'generic-occurrence-requeue-key',
                CarbonImmutable::now()->subMinute(), CarbonImmutable::now()->addHour(), $worker,
                'materialize generic occurrence requeue');
            $ledger->claimOccurrence($occurrence, $worker, CarbonImmutable::now()->addMinute(),
                'claim generic occurrence requeue');
            $ledger->transitionOccurrence($occurrence, 2, NotificationScheduleOccurrenceState::Pending,
                $worker, 'reject unguarded occurrence requeue');
        });
    }

    public function test_generic_intent_transition_cannot_requeue_a_processing_claim(): void
    {
        $ledger = new NotificationTimingLedger;
        $occurrence = CanonicalIdentifier::generate();
        $intent = CanonicalIdentifier::generate();
        $policy = CanonicalIdentifier::generate();
        $worker = CanonicalIdentifier::generate();
        $this->expectException(InvalidArgumentException::class);

        DB::transaction(function () use ($ledger, $occurrence, $intent, $policy, $worker): void {
            $ledger->materializeOccurrence($occurrence, $policy, 'generic-intent-requeue-occurrence-key',
                CarbonImmutable::now()->subMinute(), CarbonImmutable::now()->addHour(), $worker,
                'materialize generic intent requeue occurrence');
            $ledger->claimOccurrence($occurrence, $worker, CarbonImmutable::now()->addMinute(),
                'claim generic intent requeue occurrence');
            $ledger->materializeIntent($intent, $occurrence, $policy, 'account.security',
                'generic-intent-requeue-key', $worker, 'materialize generic intent requeue');
            $ledger->claimIntent($intent, $worker, CarbonImmutable::now()->addMinute(),
                'claim generic intent requeue');
            $ledger->transitionIntent($intent, 2, NotificationIntentState::Pending,
                $worker, 'reject unguarded intent requeue');
        });
    }

    public function test_intent_claim_requires_the_same_worker_to_hold_a_live_processing_occurrence_claim(): void
    {
        $ledger = new NotificationTimingLedger;
        $occurrence = CanonicalIdentifier::generate();
        $intent = CanonicalIdentifier::generate();
        $policy = CanonicalIdentifier::generate();
        $worker = CanonicalIdentifier::generate();
        $this->expectException(InvalidArgumentException::class);

        DB::transaction(function () use ($ledger, $occurrence, $intent, $policy, $worker): void {
            DB::table('communication_notification_schedule_occurrences')->insert([
                'id' => $occurrence->value, 'policy_version_id' => $policy->value,
                'idempotency_key' => 'intent-claim-unbound-occurrence',
                'scheduled_for' => CarbonImmutable::now()->subMinute(),
                'eligible_from' => CarbonImmutable::now()->subMinute(),
                'valid_until' => CarbonImmutable::now()->addHour(), 'state' => 'pending', 'revision' => 1,
                'actor_reference' => $worker->value, 'reason' => 'unbound occurrence',
                'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('communication_notification_intents')->insert([
                'id' => $intent->value, 'occurrence_id' => $occurrence->value,
                'policy_version_id' => $policy->value, 'purpose' => 'account.security',
                'idempotency_key' => 'intent-claim-unbound-intent', 'state' => 'pending', 'revision' => 1,
                'actor_reference' => $worker->value, 'reason' => 'unbound intent',
                'created_at' => now(), 'updated_at' => now(),
            ]);

            $ledger->claimIntent($intent, $worker, CarbonImmutable::now()->addMinute(),
                'reject unbound intent claim');
        });
    }

    public function test_intent_claim_rejects_a_processing_occurrence_after_its_validity_boundary(): void
    {
        $ledger = new NotificationTimingLedger;
        $occurrence = CanonicalIdentifier::generate();
        $intent = CanonicalIdentifier::generate();
        $policy = CanonicalIdentifier::generate();
        $worker = CanonicalIdentifier::generate();
        $this->expectException(InvalidArgumentException::class);

        DB::transaction(function () use ($ledger, $occurrence, $intent, $policy, $worker): void {
            DB::table('communication_notification_schedule_occurrences')->insert([
                'id' => $occurrence->value, 'policy_version_id' => $policy->value,
                'idempotency_key' => 'intent-claim-expired-occurrence',
                'scheduled_for' => CarbonImmutable::now()->subHour(),
                'eligible_from' => CarbonImmutable::now()->subHour(),
                'valid_until' => CarbonImmutable::now()->subMinute(), 'state' => 'processing', 'revision' => 2,
                'claimed_by' => $worker->value, 'claimed_until' => CarbonImmutable::now()->addMinute(),
                'actor_reference' => $worker->value, 'reason' => 'expired occurrence',
                'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('communication_notification_intents')->insert([
                'id' => $intent->value, 'occurrence_id' => $occurrence->value,
                'policy_version_id' => $policy->value, 'purpose' => 'account.security',
                'idempotency_key' => 'intent-claim-expired-intent', 'state' => 'pending', 'revision' => 1,
                'actor_reference' => $worker->value, 'reason' => 'expired intent',
                'created_at' => now(), 'updated_at' => now(),
            ]);

            $ledger->claimIntent($intent, $worker, CarbonImmutable::now()->addMinute(),
                'reject expired intent claim');
        });
    }

    public function test_pending_occurrence_expires_only_after_its_validity_boundary(): void
    {
        $ledger = new NotificationTimingLedger;
        $occurrence = CanonicalIdentifier::generate();
        $policy = CanonicalIdentifier::generate();
        $worker = CanonicalIdentifier::generate();
        $now = CarbonImmutable::parse('2027-01-03T10:00:00Z');

        DB::transaction(function () use ($ledger, $occurrence, $policy, $worker, $now): void {
            $ledger->materializeOccurrence($occurrence, $policy, 'expired-schedule-key',
                $now->subHour(), $now->subMinute(), $worker, 'materialize expiring occurrence');

            self::assertSame(2, $ledger->expireOccurrenceIfDue(
                $occurrence, 1, $now, $worker, 'expire stale notification occurrence',
            ));
            self::assertSame(NotificationScheduleOccurrenceState::Expired->value,
                DB::table('communication_notification_schedule_occurrences')->where('id', $occurrence->value)
                    ->value('state'));
            self::assertNull($ledger->expireOccurrenceIfDue(
                $occurrence, 2, $now, $worker, 'replay expired notification occurrence',
            ));
        });
    }

    public function test_pending_occurrence_before_expiry_remains_pending(): void
    {
        $ledger = new NotificationTimingLedger;
        $occurrence = CanonicalIdentifier::generate();
        $policy = CanonicalIdentifier::generate();
        $worker = CanonicalIdentifier::generate();
        $now = CarbonImmutable::parse('2027-01-03T10:00:00Z');

        DB::transaction(function () use ($ledger, $occurrence, $policy, $worker, $now): void {
            $ledger->materializeOccurrence($occurrence, $policy, 'future-expiry-key',
                $now->subHour(), $now->addMinute(), $worker, 'materialize pending occurrence');

            self::assertNull($ledger->expireOccurrenceIfDue(
                $occurrence, 1, $now, $worker, 'retain pending notification occurrence',
            ));
            self::assertSame(NotificationScheduleOccurrenceState::Pending->value,
                DB::table('communication_notification_schedule_occurrences')->where('id', $occurrence->value)
                    ->value('state'));
        });
    }

    public function test_pending_intent_expires_after_its_bound_occurrence_expires(): void
    {
        $ledger = new NotificationTimingLedger;
        $occurrence = CanonicalIdentifier::generate();
        $intent = CanonicalIdentifier::generate();
        $policy = CanonicalIdentifier::generate();
        $worker = CanonicalIdentifier::generate();
        $now = CarbonImmutable::now()->addMinute();

        DB::transaction(function () use ($ledger, $occurrence, $intent, $policy, $worker, $now): void {
            $ledger->materializeOccurrence($occurrence, $policy, 'intent-expiry-schedule-key',
                $now->subHours(2), $now->addHour(), $worker, 'materialize expiring intent occurrence');
            self::assertSame(2, $ledger->claimOccurrence(
                $occurrence, $worker, $now->addMinute(), 'claim expiring intent occurrence',
            ));
            $ledger->materializeIntent($intent, $occurrence, $policy, 'account.security',
                'intent-expiry-key', $worker, 'materialize expiring intent');
            DB::table('communication_notification_schedule_occurrences')->where('id', $occurrence->value)
                ->update(['claimed_until' => CarbonImmutable::now()->subMinute(),
                    'valid_until' => $now->subMinute()]);
            self::assertSame(3, $ledger->releaseExpiredOccurrence(
                $occurrence, 2, $worker, 'release expiring intent occurrence',
            ));
            self::assertSame(4, $ledger->expireOccurrenceIfDue(
                $occurrence, 3, $now, $worker, 'expire source occurrence before intent',
            ));
            self::assertSame(2, $ledger->expireIntentForExpiredOccurrence(
                $intent, 1, $worker, 'expire intent with source occurrence',
            ));
            self::assertSame(NotificationIntentState::Expired->value,
                DB::table('communication_notification_intents')->where('id', $intent->value)->value('state'));
            self::assertNull($ledger->expireIntentForExpiredOccurrence(
                $intent, 2, $worker, 'replay expired notification intent',
            ));
        });
    }

    public function test_pending_intent_remains_pending_until_its_bound_occurrence_expires(): void
    {
        $ledger = new NotificationTimingLedger;
        $occurrence = CanonicalIdentifier::generate();
        $intent = CanonicalIdentifier::generate();
        $policy = CanonicalIdentifier::generate();
        $worker = CanonicalIdentifier::generate();
        $now = CarbonImmutable::now();

        DB::transaction(function () use ($ledger, $occurrence, $intent, $policy, $worker, $now): void {
            $ledger->materializeOccurrence($occurrence, $policy, 'intent-active-schedule-key',
                $now->subHour(), $now->addHour(), $worker, 'materialize active intent occurrence');
            self::assertSame(2, $ledger->claimOccurrence(
                $occurrence, $worker, $now->addMinute(), 'claim active intent occurrence',
            ));
            $ledger->materializeIntent($intent, $occurrence, $policy, 'account.security',
                'intent-active-key', $worker, 'materialize active intent');
            DB::table('communication_notification_schedule_occurrences')->where('id', $occurrence->value)
                ->update(['claimed_until' => CarbonImmutable::now()->subMinute()]);
            self::assertSame(3, $ledger->releaseExpiredOccurrence(
                $occurrence, 2, $worker, 'release active intent occurrence',
            ));
            self::assertNull($ledger->expireIntentForExpiredOccurrence(
                $intent, 1, $worker, 'retain active notification intent',
            ));
            self::assertSame(NotificationIntentState::Pending->value,
                DB::table('communication_notification_intents')->where('id', $intent->value)->value('state'));
        });
    }

    public function test_expired_processing_intent_is_released_through_the_guarded_recovery_path(): void
    {
        $ledger = new NotificationTimingLedger;
        $occurrence = CanonicalIdentifier::generate();
        $intent = CanonicalIdentifier::generate();
        $policy = CanonicalIdentifier::generate();
        $worker = CanonicalIdentifier::generate();
        $recoveryActor = CanonicalIdentifier::generate();

        DB::transaction(function () use ($ledger, $occurrence, $intent, $policy, $worker, $recoveryActor): void {
            $ledger->materializeOccurrence($occurrence, $policy, 'expired-intent-release-occurrence',
                CarbonImmutable::now()->subMinute(), CarbonImmutable::now()->addHour(), $worker,
                'materialize expired intent release occurrence');
            self::assertSame(2, $ledger->claimOccurrence(
                $occurrence, $worker, CarbonImmutable::now()->addMinute(), 'claim expired intent release occurrence',
            ));
            $ledger->materializeIntent($intent, $occurrence, $policy, 'account.security',
                'expired-intent-release-key', $worker, 'materialize expired intent release');
            self::assertSame(2, $ledger->claimIntent(
                $intent, $worker, CarbonImmutable::now()->addMinute(), 'claim expired intent release',
            ));
            DB::table('communication_notification_intents')->where('id', $intent->value)
                ->update(['claimed_until' => CarbonImmutable::now()->subMinute()]);

            self::assertSame(3, $ledger->releaseExpiredIntent(
                $intent, 2, $recoveryActor, 'release expired notification intent',
            ));
            self::assertSame(NotificationIntentState::Pending->value,
                DB::table('communication_notification_intents')->where('id', $intent->value)->value('state'));
            self::assertNull(DB::table('communication_notification_intents')->where('id', $intent->value)
                ->value('claimed_by'));
            self::assertNull(DB::table('communication_notification_intents')->where('id', $intent->value)
                ->value('claimed_until'));
        });
    }

    public function test_live_processing_intent_claim_cannot_be_released(): void
    {
        $ledger = new NotificationTimingLedger;
        $occurrence = CanonicalIdentifier::generate();
        $intent = CanonicalIdentifier::generate();
        $policy = CanonicalIdentifier::generate();
        $worker = CanonicalIdentifier::generate();
        $this->expectException(InvalidArgumentException::class);

        DB::transaction(function () use ($ledger, $occurrence, $intent, $policy, $worker): void {
            $ledger->materializeOccurrence($occurrence, $policy, 'live-intent-release-occurrence',
                CarbonImmutable::now()->subMinute(), CarbonImmutable::now()->addHour(), $worker,
                'materialize live intent release occurrence');
            self::assertSame(2, $ledger->claimOccurrence(
                $occurrence, $worker, CarbonImmutable::now()->addMinute(), 'claim live intent release occurrence',
            ));
            $ledger->materializeIntent($intent, $occurrence, $policy, 'account.security',
                'live-intent-release-key', $worker, 'materialize live intent release');
            self::assertSame(2, $ledger->claimIntent(
                $intent, $worker, CarbonImmutable::now()->addMinute(), 'claim live intent release',
            ));
            $ledger->releaseExpiredIntent($intent, 2, $worker, 'reject live intent release');
        });
    }

    public function test_intent_materialization_rejects_conflicting_idempotency_binding(): void
    {
        $ledger = new NotificationTimingLedger;
        $occurrence = CanonicalIdentifier::generate();
        $conflictingOccurrence = CanonicalIdentifier::generate();
        $intent = CanonicalIdentifier::generate();
        $conflictingIntent = CanonicalIdentifier::generate();
        $policy = CanonicalIdentifier::generate();
        $worker = CanonicalIdentifier::generate();
        $this->expectException(InvalidArgumentException::class);

        DB::transaction(function () use (
            $ledger, $occurrence, $conflictingOccurrence, $intent, $conflictingIntent, $policy, $worker,
        ): void {
            $scheduledFor = CarbonImmutable::now()->subMinute();
            $validUntil = CarbonImmutable::now()->addHour();
            $ledger->materializeOccurrence($occurrence, $policy, 'conflicting-intent-occurrence',
                $scheduledFor, $validUntil, $worker, 'materialize conflicting intent occurrence');
            $ledger->claimOccurrence($occurrence, $worker, CarbonImmutable::now()->addMinute(),
                'claim conflicting intent occurrence');
            $ledger->materializeIntent($intent, $occurrence, $policy, 'account.security',
                'conflicting-intent-key', $worker, 'materialize original intent');
            $ledger->materializeOccurrence($conflictingOccurrence, $policy, 'conflicting-intent-other-occurrence',
                $scheduledFor, $validUntil, $worker, 'materialize conflicting other occurrence');
            $ledger->claimOccurrence($conflictingOccurrence, $worker, CarbonImmutable::now()->addMinute(),
                'claim conflicting other occurrence');
            $ledger->materializeIntent($conflictingIntent, $conflictingOccurrence, $policy, 'account.security',
                'conflicting-intent-key', $worker, 'reject conflicting intent binding');
        });
    }

    public function test_intent_claim_rejects_a_non_future_lease_before_loading_the_intent(): void
    {
        $ledger = new NotificationTimingLedger;
        $this->expectException(InvalidArgumentException::class);

        DB::transaction(function () use ($ledger): void {
            $ledger->claimIntent(
                CanonicalIdentifier::generate(), CanonicalIdentifier::generate(),
                CarbonImmutable::now(), 'reject non-future intent lease',
            );
        });
    }

    public function test_intent_transition_rejects_a_stale_revision(): void
    {
        $ledger = new NotificationTimingLedger;
        $occurrence = CanonicalIdentifier::generate();
        $intent = CanonicalIdentifier::generate();
        $policy = CanonicalIdentifier::generate();
        $worker = CanonicalIdentifier::generate();
        $this->expectException(InvalidArgumentException::class);

        DB::transaction(function () use ($ledger, $occurrence, $intent, $policy, $worker): void {
            $ledger->materializeOccurrence($occurrence, $policy, 'stale-intent-transition-occurrence',
                CarbonImmutable::now()->subMinute(), CarbonImmutable::now()->addHour(), $worker,
                'materialize stale intent transition occurrence');
            $ledger->claimOccurrence($occurrence, $worker, CarbonImmutable::now()->addMinute(),
                'claim stale intent transition occurrence');
            $ledger->materializeIntent($intent, $occurrence, $policy, 'account.security',
                'stale-intent-transition-key', $worker, 'materialize stale intent transition');
            $ledger->transitionIntent($intent, 99, NotificationIntentState::Completed, $worker,
                'reject stale intent transition');
        });
    }

    public function test_occurrence_materialization_rejects_invalid_validity_and_identity_replays(): void
    {
        $ledger = new NotificationTimingLedger;
        $occurrence = CanonicalIdentifier::generate();
        $policy = CanonicalIdentifier::generate();
        $actor = CanonicalIdentifier::generate();
        $scheduledFor = CarbonImmutable::now()->subMinute();

        try {
            DB::transaction(function () use ($ledger, $occurrence, $policy, $actor, $scheduledFor): void {
                $ledger->materializeOccurrence($occurrence, $policy, 'invalid-validity-key',
                    $scheduledFor, $scheduledFor, $actor, 'reject invalid occurrence validity');
            });
            self::fail('An occurrence with an invalid validity boundary was accepted.');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('Notification occurrence validity is unavailable.', $exception->getMessage());
        }

        DB::transaction(function () use ($ledger, $occurrence, $policy, $actor, $scheduledFor): void {
            $ledger->materializeOccurrence($occurrence, $policy, 'identity-replay-original-key',
                $scheduledFor, $scheduledFor->addHour(), $actor, 'materialize identity replay occurrence');
            $this->expectException(InvalidArgumentException::class);
            $ledger->materializeOccurrence($occurrence, $policy, 'identity-replay-changed-key',
                $scheduledFor, $scheduledFor->addHour(), $actor, 'reject duplicate occurrence identity');
        });
    }

    public function test_occurrence_materialization_rejects_a_conflicting_idempotency_binding(): void
    {
        $ledger = new NotificationTimingLedger;
        $occurrence = CanonicalIdentifier::generate();
        $otherOccurrence = CanonicalIdentifier::generate();
        $policy = CanonicalIdentifier::generate();
        $actor = CanonicalIdentifier::generate();
        $scheduledFor = CarbonImmutable::now()->subMinute();
        $this->expectException(InvalidArgumentException::class);

        DB::transaction(function () use ($ledger, $occurrence, $otherOccurrence, $policy, $actor, $scheduledFor): void {
            $ledger->materializeOccurrence($occurrence, $policy, 'occurrence-conflict-key',
                $scheduledFor, $scheduledFor->addHour(), $actor, 'materialize original occurrence binding');
            $ledger->materializeOccurrence($otherOccurrence, $policy, 'occurrence-conflict-key',
                $scheduledFor, $scheduledFor->addHour(), $actor, 'reject conflicting occurrence binding');
        });
    }

    public function test_timing_ledger_rejects_calls_outside_transaction_and_invalid_input_contracts(): void
    {
        $ledger = new NotificationTimingLedger;
        DB::rollBack();
        try {
            $ledger->materializeOccurrence(
                CanonicalIdentifier::generate(), CanonicalIdentifier::generate(), 'valid-key',
                CarbonImmutable::now(), null, CanonicalIdentifier::generate(), 'outside transaction',
            );
            self::fail('Timing work was accepted outside its owning transaction.');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('Notification timing work requires its owning transaction.', $exception->getMessage());
        } finally {
            DB::beginTransaction();
        }
    }

    public function test_timing_ledger_rejects_invalid_identifier_key_and_reason_contracts(): void
    {
        $ledger = new NotificationTimingLedger;
        $occurrence = CanonicalIdentifier::generate();
        $policy = CanonicalIdentifier::generate();
        $actor = CanonicalIdentifier::generate();

        try {
            DB::transaction(function () use ($ledger, $occurrence, $policy, $actor): void {
                $ledger->materializeOccurrence($occurrence, $policy, 'invalid key',
                    CarbonImmutable::now()->subMinute(), null, $actor, 'invalid idempotency key');
            });
            self::fail('An invalid idempotency key was accepted.');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('Notification timing idempotency key is unavailable.', $exception->getMessage());
        }

        try {
            DB::transaction(function () use ($ledger, $occurrence, $policy, $actor): void {
                $ledger->materializeIntent(CanonicalIdentifier::generate(), $occurrence, $policy, 'Invalid Purpose',
                    'valid-purpose-key', $actor, 'invalid purpose');
            });
            self::fail('An invalid intent purpose was accepted.');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('Notification intent purpose is unavailable.', $exception->getMessage());
        }

        try {
            DB::transaction(function () use ($ledger, $occurrence, $policy, $actor): void {
                $ledger->materializeOccurrence($occurrence, $policy, 'valid-reason-key',
                    CarbonImmutable::now()->subMinute(), null, $actor, ' leading whitespace');
            });
            self::fail('An invalid timing reason was accepted.');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('Notification timing operation reason is invalid.', $exception->getMessage());
        }
    }

    public function test_occurrence_claim_and_recovery_reject_invalid_lease_and_live_claim(): void
    {
        $ledger = new NotificationTimingLedger;
        $occurrence = CanonicalIdentifier::generate();
        $policy = CanonicalIdentifier::generate();
        $worker = CanonicalIdentifier::generate();

        try {
            DB::transaction(function () use ($ledger, $occurrence, $worker): void {
                $ledger->claimOccurrence($occurrence, $worker, CarbonImmutable::now(), 'reject invalid occurrence lease');
            });
            self::fail('A non-future occurrence lease was accepted.');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('Notification occurrence claim lease is unavailable.', $exception->getMessage());
        }

        $this->expectException(InvalidArgumentException::class);
        DB::transaction(function () use ($ledger, $occurrence, $policy, $worker): void {
            $ledger->materializeOccurrence($occurrence, $policy, 'live-occurrence-recovery-key',
                CarbonImmutable::now()->subMinute(), CarbonImmutable::now()->addHour(), $worker,
                'materialize live occurrence recovery');
            $ledger->claimOccurrence($occurrence, $worker, CarbonImmutable::now()->addMinute(),
                'claim live occurrence recovery');
            $ledger->releaseExpiredOccurrence($occurrence, 2, $worker, 'reject live occurrence recovery');
        });
    }

    public function test_occurrence_transition_rejects_stale_revision_and_invalid_terminal_transition(): void
    {
        $ledger = new NotificationTimingLedger;
        $occurrence = CanonicalIdentifier::generate();
        $policy = CanonicalIdentifier::generate();
        $worker = CanonicalIdentifier::generate();

        try {
            DB::transaction(function () use ($ledger, $occurrence, $worker): void {
                $ledger->transitionOccurrence($occurrence, 1, NotificationScheduleOccurrenceState::Completed,
                    $worker, 'reject stale occurrence transition');
            });
            self::fail('A missing occurrence transition was accepted.');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('Notification occurrence is unavailable or stale.', $exception->getMessage());
        }

        $this->expectException(InvalidArgumentException::class);
        DB::transaction(function () use ($ledger, $occurrence, $policy, $worker): void {
            $ledger->materializeOccurrence($occurrence, $policy, 'terminal-occurrence-transition-key',
                CarbonImmutable::now()->subMinute(), CarbonImmutable::now()->addHour(), $worker,
                'materialize terminal occurrence transition');
            $ledger->transitionOccurrence($occurrence, 1, NotificationScheduleOccurrenceState::Completed,
                $worker, 'complete occurrence transition');
            $ledger->transitionOccurrence($occurrence, 2, NotificationScheduleOccurrenceState::Pending,
                $worker, 'reject terminal occurrence transition');
        });
    }

    public function test_expire_intent_rejects_a_changed_policy_binding(): void
    {
        $ledger = new NotificationTimingLedger;
        $occurrence = CanonicalIdentifier::generate();
        $intent = CanonicalIdentifier::generate();
        $policy = CanonicalIdentifier::generate();
        $worker = CanonicalIdentifier::generate();
        $this->expectException(InvalidArgumentException::class);

        DB::transaction(function () use ($ledger, $occurrence, $intent, $policy, $worker): void {
            $ledger->materializeOccurrence($occurrence, $policy, 'changed-policy-occurrence-key',
                CarbonImmutable::now()->subHour(), CarbonImmutable::now()->subMinute(), $worker,
                'materialize changed policy occurrence');
            $ledger->materializeIntent($intent, $occurrence, $policy, 'account.security',
                'changed-policy-intent-key', $worker, 'materialize changed policy intent');
            DB::table('communication_notification_intents')->where('id', $intent->value)->update([
                'policy_version_id' => CanonicalIdentifier::generate()->value,
            ]);
            $ledger->expireIntentForExpiredOccurrence($intent, 1, $worker, 'reject changed policy binding');
        });
    }

    public function test_intent_replay_identity_and_stale_expiry_guards_are_enforced(): void
    {
        $ledger = new NotificationTimingLedger;
        $occurrence = CanonicalIdentifier::generate();
        $intent = CanonicalIdentifier::generate();
        $policy = CanonicalIdentifier::generate();
        $worker = CanonicalIdentifier::generate();

        DB::transaction(function () use ($ledger, $occurrence, $intent, $policy, $worker): void {
            $ledger->materializeOccurrence($occurrence, $policy, 'intent-replay-guard-occurrence',
                CarbonImmutable::now()->subMinute(), CarbonImmutable::now()->addHour(), $worker,
                'materialize intent replay guard occurrence');
            $ledger->claimOccurrence($occurrence, $worker, CarbonImmutable::now()->addMinute(),
                'claim intent replay guard occurrence');
            $ledger->materializeIntent($intent, $occurrence, $policy, 'account.security',
                'intent-replay-guard-key', $worker, 'materialize intent replay guard');
            $ledger->materializeIntent($intent, $occurrence, $policy, 'account.security',
                'intent-replay-guard-key', $worker, 'replay identical intent binding');

            try {
                $ledger->materializeIntent($intent, $occurrence, $policy, 'account.security',
                    'intent-replay-guard-conflict-key', $worker, 'reject intent identity conflict');
                self::fail('A conflicting intent identity was accepted.');
            } catch (InvalidArgumentException $exception) {
                self::assertSame('Notification intent identity already exists.', $exception->getMessage());
            }

            try {
                $ledger->expireOccurrenceIfDue(CanonicalIdentifier::generate(), 1, CarbonImmutable::now(),
                    $worker, 'reject stale occurrence expiry');
                self::fail('A missing occurrence expiry was accepted.');
            } catch (InvalidArgumentException $exception) {
                self::assertSame('Notification occurrence is unavailable or stale.', $exception->getMessage());
            }

            try {
                $ledger->expireIntentForExpiredOccurrence(CanonicalIdentifier::generate(), 1, $worker,
                    'reject stale intent expiry');
                self::fail('A missing intent expiry was accepted.');
            } catch (InvalidArgumentException $exception) {
                self::assertSame('Notification intent is unavailable or stale.', $exception->getMessage());
            }
        });
    }
}

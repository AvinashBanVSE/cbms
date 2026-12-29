<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Communication\NotificationDeliveryLedger;
use App\Application\Communication\NotificationDigestCollectionState;
use App\Application\Communication\NotificationDigestExecution;
use App\Application\Communication\NotificationDigestLedger;
use App\Application\Communication\NotificationTimingLedger;
use App\Shared\Identity\CanonicalIdentifier;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\TestCase;

final class NotificationDigestLedgerTest extends TestCase
{
    use DatabaseTransactions;

    public function test_digest_collection_is_idempotent_deduplicated_and_terminally_closed(): void
    {
        $ledger = new NotificationDigestLedger;
        $collection = CanonicalIdentifier::generate();
        $occurrence = CanonicalIdentifier::generate();
        $intent = CanonicalIdentifier::generate();
        $policy = CanonicalIdentifier::generate();
        $event = CanonicalIdentifier::generate();
        $actor = CanonicalIdentifier::generate();
        DB::transaction(function () use ($ledger, $collection, $occurrence, $intent, $policy, $event, $actor): void {
            DB::table('communication_notification_schedule_occurrences')->insert([
                'id' => $occurrence->value, 'policy_version_id' => $policy->value,
                'idempotency_key' => 'digest-source-schedule', 'scheduled_for' => CarbonImmutable::now()->subMinute(),
                'eligible_from' => CarbonImmutable::now()->subMinute(), 'valid_until' => CarbonImmutable::now()->addHour(),
                'state' => 'processing', 'revision' => 2, 'actor_reference' => $actor->value,
                'reason' => 'digest source occurrence', 'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('communication_notification_intents')->insert([
                'id' => $intent->value, 'occurrence_id' => $occurrence->value, 'policy_version_id' => $policy->value,
                'purpose' => 'account.security', 'idempotency_key' => 'digest-source-intent',
                'state' => 'processing', 'revision' => 2, 'actor_reference' => $actor->value,
                'reason' => 'digest source intent', 'created_at' => now(), 'updated_at' => now(),
            ]);
            $start = CarbonImmutable::now()->subHour();
            $end = CarbonImmutable::now()->addHour();
            $ledger->openCollection($collection, $occurrence, $intent, $policy, 'recipient-reference', $start, $end,
                'digest-key-1', $actor, 'open digest collection');
            $ledger->openCollection($collection, $occurrence, $intent, $policy, 'recipient-reference', $start, $end,
                'digest-key-1', $actor, 'replay digest collection');
            $ledger->addItem($collection, $event, 'item-reference-1', 'membership-key-1', $actor,
                'add digest item');
            $ledger->addItem($collection, $event, 'item-reference-1', 'membership-key-1', $actor,
                'replay digest item');
            self::assertSame(2, $ledger->closeCollection($collection, 1, $actor,
                'close digest collection'));
            self::assertSame(NotificationDigestCollectionState::Closed->value,
                DB::table('communication_notification_digest_collections')->where('id', $collection->value)
                    ->value('state'));
            self::assertSame(1, DB::table('communication_notification_digest_items')
                ->where('collection_id', $collection->value)->count());
        });
    }

    public function test_digest_items_cannot_be_added_after_terminal_close(): void
    {
        $ledger = new NotificationDigestLedger;
        $collection = CanonicalIdentifier::generate();
        $occurrence = CanonicalIdentifier::generate();
        $intent = CanonicalIdentifier::generate();
        $policy = CanonicalIdentifier::generate();
        $actor = CanonicalIdentifier::generate();
        $this->expectException(InvalidArgumentException::class);
        DB::transaction(function () use ($ledger, $collection, $occurrence, $intent, $policy, $actor): void {
            DB::table('communication_notification_schedule_occurrences')->insert([
                'id' => $occurrence->value, 'policy_version_id' => $policy->value,
                'idempotency_key' => 'digest-source-schedule-2', 'scheduled_for' => CarbonImmutable::now()->subMinute(),
                'eligible_from' => CarbonImmutable::now()->subMinute(), 'valid_until' => CarbonImmutable::now()->addHour(),
                'state' => 'processing', 'revision' => 2, 'actor_reference' => $actor->value,
                'reason' => 'digest source occurrence 2', 'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('communication_notification_intents')->insert([
                'id' => $intent->value, 'occurrence_id' => $occurrence->value, 'policy_version_id' => $policy->value,
                'purpose' => 'account.security', 'idempotency_key' => 'digest-source-intent-2',
                'state' => 'processing', 'revision' => 2, 'actor_reference' => $actor->value,
                'reason' => 'digest source intent 2', 'created_at' => now(), 'updated_at' => now(),
            ]);
            $ledger->openCollection($collection, $occurrence, $intent, $policy,
                'recipient-reference', CarbonImmutable::now()->subHour(), CarbonImmutable::now()->addHour(),
                'digest-key-2', $actor, 'open second digest');
            $ledger->closeCollection($collection, 1, $actor, 'close second digest');
            $ledger->addItem($collection, CanonicalIdentifier::generate(), 'late-item', 'late-membership', $actor,
                'late digest item');
        });
    }

    public function test_digest_collection_replay_rejects_a_changed_window(): void
    {
        $ledger = new NotificationDigestLedger;
        $collection = CanonicalIdentifier::generate();
        $occurrence = CanonicalIdentifier::generate();
        $intent = CanonicalIdentifier::generate();
        $policy = CanonicalIdentifier::generate();
        $actor = CanonicalIdentifier::generate();
        $this->expectException(InvalidArgumentException::class);

        DB::transaction(function () use ($ledger, $collection, $occurrence, $intent, $policy, $actor): void {
            DB::table('communication_notification_schedule_occurrences')->insert([
                'id' => $occurrence->value, 'policy_version_id' => $policy->value,
                'idempotency_key' => 'digest-window-schedule', 'scheduled_for' => CarbonImmutable::now()->subMinute(),
                'eligible_from' => CarbonImmutable::now()->subMinute(), 'valid_until' => CarbonImmutable::now()->addHour(),
                'state' => 'processing', 'revision' => 2, 'actor_reference' => $actor->value,
                'reason' => 'digest window source occurrence', 'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('communication_notification_intents')->insert([
                'id' => $intent->value, 'occurrence_id' => $occurrence->value, 'policy_version_id' => $policy->value,
                'purpose' => 'account.security', 'idempotency_key' => 'digest-window-intent',
                'state' => 'processing', 'revision' => 2, 'actor_reference' => $actor->value,
                'reason' => 'digest window source intent', 'created_at' => now(), 'updated_at' => now(),
            ]);
            $start = CarbonImmutable::parse('2027-01-03T10:00:00Z');
            $end = CarbonImmutable::parse('2027-01-03T11:00:00Z');
            $ledger->openCollection($collection, $occurrence, $intent, $policy,
                'recipient-reference', $start, $end, 'digest-window-key', $actor, 'open digest window');
            $ledger->openCollection($collection, $occurrence, $intent, $policy,
                'recipient-reference', $start->addMinute(), $end, 'digest-window-key', $actor,
                'reject changed digest window');
        });
    }

    public function test_closed_digest_materializes_delivery_then_completes_intent_and_occurrence(): void
    {
        $digest = new NotificationDigestLedger;
        $execution = new NotificationDigestExecution(new NotificationTimingLedger, new NotificationDeliveryLedger);
        $collection = CanonicalIdentifier::generate();
        $occurrence = CanonicalIdentifier::generate();
        $intent = CanonicalIdentifier::generate();
        $policy = CanonicalIdentifier::generate();
        $delivery = CanonicalIdentifier::generate();
        $actor = CanonicalIdentifier::generate();
        DB::transaction(function () use ($digest, $execution, $collection, $occurrence, $intent, $policy, $delivery, $actor): void {
            DB::table('communication_notification_schedule_occurrences')->insert([
                'id' => $occurrence->value, 'policy_version_id' => $policy->value,
                'idempotency_key' => 'digest-execution-schedule', 'scheduled_for' => CarbonImmutable::now()->subMinute(),
                'eligible_from' => CarbonImmutable::now()->subMinute(), 'valid_until' => CarbonImmutable::now()->addHour(),
                'state' => 'processing', 'revision' => 2, 'actor_reference' => $actor->value,
                'reason' => 'digest execution occurrence', 'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('communication_notification_intents')->insert([
                'id' => $intent->value, 'occurrence_id' => $occurrence->value, 'policy_version_id' => $policy->value,
                'purpose' => 'account.security', 'idempotency_key' => 'digest-execution-intent',
                'state' => 'processing', 'revision' => 2, 'actor_reference' => $actor->value,
                'reason' => 'digest execution intent', 'created_at' => now(), 'updated_at' => now(),
            ]);
            $digest->openCollection($collection, $occurrence, $intent, $policy, 'recipient-reference',
                CarbonImmutable::now()->subHour(), CarbonImmutable::now()->addHour(),
                'digest-execution-key', $actor, 'open executable digest');
            $digest->closeCollection($collection, 1, $actor, 'close executable digest');
            $validUntil = CarbonImmutable::now()->addHour();
            $execution->materializeClosedCollection($collection, $delivery, 'email',
                $validUntil, $actor, 'materialize executable digest');
            $execution->materializeClosedCollection($collection, $delivery, 'email',
                $validUntil, $actor, 'replay executable digest');
            self::assertSame('pending', DB::table('communication_notification_deliveries')
                ->where('id', $delivery->value)->value('state'));
            self::assertSame('completed', DB::table('communication_notification_intents')
                ->where('id', $intent->value)->value('state'));
            self::assertSame('completed', DB::table('communication_notification_schedule_occurrences')
                ->where('id', $occurrence->value)->value('state'));
        });
    }

    public function test_completed_digest_replay_rejects_changed_delivery_binding(): void
    {
        $digest = new NotificationDigestLedger;
        $execution = new NotificationDigestExecution(new NotificationTimingLedger, new NotificationDeliveryLedger);
        $collection = CanonicalIdentifier::generate();
        $occurrence = CanonicalIdentifier::generate();
        $intent = CanonicalIdentifier::generate();
        $policy = CanonicalIdentifier::generate();
        $delivery = CanonicalIdentifier::generate();
        $actor = CanonicalIdentifier::generate();
        $this->expectException(InvalidArgumentException::class);

        DB::transaction(function () use ($digest, $execution, $collection, $occurrence, $intent, $policy, $delivery, $actor): void {
            DB::table('communication_notification_schedule_occurrences')->insert([
                'id' => $occurrence->value, 'policy_version_id' => $policy->value,
                'idempotency_key' => 'digest-replay-binding-schedule',
                'scheduled_for' => CarbonImmutable::now()->subMinute(),
                'eligible_from' => CarbonImmutable::now()->subMinute(), 'valid_until' => CarbonImmutable::now()->addHour(),
                'state' => 'processing', 'revision' => 2, 'actor_reference' => $actor->value,
                'reason' => 'digest replay binding occurrence', 'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('communication_notification_intents')->insert([
                'id' => $intent->value, 'occurrence_id' => $occurrence->value, 'policy_version_id' => $policy->value,
                'purpose' => 'account.security', 'idempotency_key' => 'digest-replay-binding-intent',
                'state' => 'processing', 'revision' => 2, 'actor_reference' => $actor->value,
                'reason' => 'digest replay binding intent', 'created_at' => now(), 'updated_at' => now(),
            ]);
            $digest->openCollection($collection, $occurrence, $intent, $policy, 'recipient-reference',
                CarbonImmutable::now()->subHour(), CarbonImmutable::now()->addHour(),
                'digest-replay-binding-key', $actor, 'open replay binding digest');
            $digest->closeCollection($collection, 1, $actor, 'close replay binding digest');
            $validUntil = CarbonImmutable::now()->addHour();
            $execution->materializeClosedCollection($collection, $delivery, 'email',
                $validUntil, $actor, 'materialize replay binding digest');
            DB::table('communication_notification_deliveries')->where('id', $delivery->value)
                ->update(['channel' => 'sms']);
            $execution->materializeClosedCollection($collection, $delivery, 'email',
                $validUntil, $actor, 'reject changed replay binding');
        });
    }
}

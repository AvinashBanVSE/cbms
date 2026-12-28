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
        $ledger = new NotificationTimingLedger();
        $occurrence = CanonicalIdentifier::generate();
        $intent = CanonicalIdentifier::generate();
        $policy = CanonicalIdentifier::generate();
        $worker = CanonicalIdentifier::generate();
        DB::transaction(function () use ($ledger, $occurrence, $intent, $policy, $worker): void {
            $ledger->materializeOccurrence($occurrence, $policy, 'schedule-key-1',
                CarbonImmutable::now()->subMinute(), CarbonImmutable::now()->addHour(), $worker,
                'materialize schedule occurrence');
            $ledger->materializeOccurrence($occurrence, $policy, 'schedule-key-1',
                CarbonImmutable::now()->subMinute(), CarbonImmutable::now()->addHour(), $worker,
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

    public function test_future_occurrence_and_terminal_lifecycle_are_rejected(): void
    {
        self::assertFalse(NotificationScheduleOccurrenceState::Completed
            ->allowsTransitionTo(NotificationScheduleOccurrenceState::Pending));
        self::assertFalse(NotificationIntentState::Suppressed
            ->allowsTransitionTo(NotificationIntentState::Processing));
        $ledger = new NotificationTimingLedger();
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
}

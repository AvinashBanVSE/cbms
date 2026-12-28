<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Communication\NotificationDeliveryAttemptOutcome;
use App\Application\Communication\NotificationDeliveryAttemptState;
use App\Application\Communication\NotificationDeliveryLedger;
use App\Application\Communication\NotificationDeliveryState;
use App\Shared\Identity\CanonicalIdentifier;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\TestCase;

final class NotificationDeliveryLedgerTest extends TestCase
{
    use DatabaseTransactions;

    public function test_materialization_claim_and_attempt_boundary_are_durable_and_idempotent(): void
    {
        $ledger = new NotificationDeliveryLedger();
        $delivery = CanonicalIdentifier::generate();
        $actor = CanonicalIdentifier::generate();
        DB::transaction(function () use ($ledger, $delivery, $actor): void {
            $ledger->materializePending($delivery, null, null, 'recipient-reference', 'account.security',
                'email', 'delivery-key-1', CarbonImmutable::now()->addHour(), $actor, 'materialize notification');
            $ledger->materializePending($delivery, null, null, 'recipient-reference', 'account.security',
                'email', 'delivery-key-1', CarbonImmutable::now()->addHour(), $actor, 'replay notification');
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

    public function test_terminal_delivery_and_attempt_transitions_are_rejected(): void
    {
        self::assertFalse(NotificationDeliveryState::Completed->allowsTransitionTo(NotificationDeliveryState::Pending));
        self::assertFalse(NotificationDeliveryAttemptState::Closed->allowsTransitionTo(NotificationDeliveryAttemptState::Dispatching));
        $this->expectException(InvalidArgumentException::class);
        (new NotificationDeliveryLedger())->transitionAttempt(
            CanonicalIdentifier::generate(), 1, NotificationDeliveryAttemptState::Closed, null,
            CanonicalIdentifier::generate(), 'invalid terminal attempt');
    }
}

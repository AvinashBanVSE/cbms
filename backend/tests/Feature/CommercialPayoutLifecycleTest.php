<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Authorization\AuthorityChangeGuard;
use App\Application\Commercial\CommercialPayoutDefinition;
use App\Application\Commercial\CommercialPayoutOutcomeEvidence;
use App\Application\Commercial\CommercialPayoutState;
use App\Application\Commercial\CommercialPayoutStore;
use App\Application\Commercial\CommercialSettlementObligationDefinition;
use App\Application\Commercial\CommercialSettlementObligationStore;
use App\Shared\Identity\CanonicalIdentifier;
use App\Shared\Security\SecurityChangeFence;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\TestCase;

final class CommercialPayoutLifecycleTest extends TestCase implements AuthorityChangeGuard
{
    use DatabaseTransactions;

    public function verify(string $operation, ?CanonicalIdentifier $actor, array $before, array $after, string $reason): void
    {
        SecurityChangeFence::assertHeld();
        self::assertNotNull($actor);
        self::assertNotSame('', trim($reason));
    }

    public function test_reserves_multiple_obligations_and_requires_verified_payout_outcome(): void
    {
        [$actor, $obligations, $payouts] = $this->fixtures();
        $obligations->register(new CommercialSettlementObligationDefinition(
            'commercial-account:settlement-1', 'obligation:one', 'provider:one', 600, 'INR',
        ), $actor, 'register first settlement obligation');
        $obligations->register(new CommercialSettlementObligationDefinition(
            'commercial-account:settlement-1', 'obligation:two', 'provider:one', 400, 'INR',
        ), $actor, 'register second settlement obligation');

        $definition = new CommercialPayoutDefinition(
            'commercial-account:settlement-1', 'provider:one', 'bank:test', 'INR', [
                ['obligation_reference' => 'obligation:one', 'amount_minor' => 600],
                ['obligation_reference' => 'obligation:two', 'amount_minor' => 400],
            ], 'payout:key:one',
        );
        $payout = $payouts->initiate($definition, $actor, 'reserve approved settlement payout');
        self::assertSame($payout->value, $payouts->initiate($definition, $actor, 'replay settlement payout')->value);
        $snapshot = $payouts->snapshot($payout);
        self::assertSame(CommercialPayoutState::Pending->value, $snapshot['state']);
        self::assertSame('bank:test', $snapshot['method_reference']);
        self::assertSame('payout:key:one', $snapshot['idempotency_key']);
        self::assertSame([
            ['obligation_reference' => 'obligation:one', 'amount_minor' => 600, 'currency' => 'INR'],
            ['obligation_reference' => 'obligation:two', 'amount_minor' => 400, 'currency' => 'INR'],
        ], $snapshot['allocations']);
        self::assertSame(2, DB::table('commercial_payout_allocations')->where('payout_id', $payout->value)->count());

        $payouts->process($payout, 1, $actor, 'begin verified payout execution');
        $payouts->recordOutcome($payout, 2, new CommercialPayoutOutcomeEvidence(
            CommercialPayoutState::Successful, 'provider-payout:one', 1000, 'INR', 'evidence:payout:one',
        ), $actor, 'record confirmed payout');
        self::assertSame(CommercialPayoutState::Successful->value, $payouts->snapshot($payout)['state']);
        self::assertSame(3, DB::table('commercial_payout_history')->where('payout_id', $payout->value)->count());
    }

    public function test_rejects_wrong_beneficiary_and_over_allocation_while_cancel_releases_reservation(): void
    {
        [$actor, $obligations, $payouts] = $this->fixtures();
        $obligations->register(new CommercialSettlementObligationDefinition(
            'commercial-account:settlement-1', 'obligation:one', 'provider:one', 500, 'INR',
        ), $actor, 'register bounded settlement obligation');

        try {
            $payouts->initiate(new CommercialPayoutDefinition(
                'commercial-account:settlement-1', 'provider:two', 'bank:test', 'INR',
                [['obligation_reference' => 'obligation:one', 'amount_minor' => 100]], 'payout:key:wrong-beneficiary',
            ), $actor, 'reject wrong payout beneficiary');
            self::fail('A payout for the wrong beneficiary was accepted.');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('Commercial payout obligation is unavailable.', $exception->getMessage());
        }

        $first = $payouts->initiate(new CommercialPayoutDefinition(
            'commercial-account:settlement-1', 'provider:one', 'bank:test', 'INR',
            [['obligation_reference' => 'obligation:one', 'amount_minor' => 400]], 'payout:key:first',
        ), $actor, 'reserve first payout');
        $payouts->cancel($first, 1, $actor, 'cancel before payout execution');

        $second = $payouts->initiate(new CommercialPayoutDefinition(
            'commercial-account:settlement-1', 'provider:one', 'bank:test', 'INR',
            [['obligation_reference' => 'obligation:one', 'amount_minor' => 500]], 'payout:key:second',
        ), $actor, 'reserve released obligation');
        self::assertSame(CommercialPayoutState::Pending->value, $payouts->snapshot($second)['state']);

        try {
            $payouts->initiate(new CommercialPayoutDefinition(
                'commercial-account:settlement-1', 'provider:one', 'bank:test', 'INR',
                [['obligation_reference' => 'obligation:one', 'amount_minor' => 1]], 'payout:key:third',
            ), $actor, 'reject over allocated obligation');
            self::fail('An over-allocated payout was accepted.');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('Commercial payout allocation exceeds the available obligation.', $exception->getMessage());
        }
    }

    /** @return array{CanonicalIdentifier,CommercialSettlementObligationStore,CommercialPayoutStore} */
    private function fixtures(): array
    {
        $actor = CanonicalIdentifier::generate();

        return [$actor, new CommercialSettlementObligationStore($this), new CommercialPayoutStore($this)];
    }
}

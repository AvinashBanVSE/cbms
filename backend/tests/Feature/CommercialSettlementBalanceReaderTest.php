<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Authorization\AuthorityChangeGuard;
use App\Application\Commercial\CommercialPayoutDefinition;
use App\Application\Commercial\CommercialPayoutOutcomeEvidence;
use App\Application\Commercial\CommercialPayoutState;
use App\Application\Commercial\CommercialPayoutStore;
use App\Application\Commercial\CommercialSettlementBalanceReader;
use App\Application\Commercial\CommercialSettlementObligationDefinition;
use App\Application\Commercial\CommercialSettlementObligationStore;
use App\Shared\Identity\CanonicalIdentifier;
use App\Shared\Security\SecurityChangeFence;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

final class CommercialSettlementBalanceReaderTest extends TestCase implements AuthorityChangeGuard
{
    use DatabaseTransactions;

    public function verify(string $operation, ?CanonicalIdentifier $actor, array $before, array $after, string $reason): void
    {
        SecurityChangeFence::assertHeld();
        self::assertNotNull($actor);
        self::assertNotSame('', trim($reason));
    }

    public function test_derives_reserved_settled_and_outstanding_amounts_from_payout_states(): void
    {
        [$actor, $obligation, $payouts] = $this->fixture();
        $reader = new CommercialSettlementBalanceReader;

        $initial = $reader->read('provider.main', 'obligation.1');
        self::assertSame(1000, $initial->amountMinor);
        self::assertSame(400, $initial->reservedMinor);
        self::assertSame(0, $initial->settledMinor);
        self::assertSame('unsettled', $initial->status());

        $payoutStore = new CommercialPayoutStore($this);
        $payoutStore->process($payouts[0], 1, $actor, 'process first settlement');
        $reserved = $reader->read('provider.main', 'obligation.1');
        self::assertSame(400, $reserved->reservedMinor);
        self::assertSame(1000, $reserved->outstandingMinor);

        $payoutStore->recordOutcome($payouts[0], 2, new CommercialPayoutOutcomeEvidence(
            CommercialPayoutState::Successful, 'provider.payout.1', 400, 'INR', 'evidence.payout.1',
        ), $actor, 'confirm first settlement');
        $settled = $reader->read('provider.main', 'obligation.1');
        self::assertSame(0, $settled->reservedMinor);
        self::assertSame(400, $settled->settledMinor);
        self::assertSame(600, $settled->outstandingMinor);
        self::assertSame('partially_settled', $settled->status());

        $second = $payoutStore->initiate(new CommercialPayoutDefinition(
            'provider.main', 'provider.beneficiary', 'bank.method', 'INR',
            [['obligation_reference' => 'obligation.1', 'amount_minor' => 600]], 'payout.2',
        ), $actor, 'initiate final settlement');
        $payoutStore->recordOutcome($second, 1, new CommercialPayoutOutcomeEvidence(
            CommercialPayoutState::Successful, 'provider.payout.2', 600, 'INR', 'evidence.payout.2',
        ), $actor, 'confirm final settlement');
        $complete = $reader->read('provider.main', 'obligation.1');
        self::assertSame(1000, $complete->settledMinor);
        self::assertSame(0, $complete->outstandingMinor);
        self::assertSame('fully_settled', $complete->status());
    }

    public function test_failed_payout_does_not_extinguish_the_underlying_obligation(): void
    {
        [$actor, , $payouts] = $this->fixture();
        $store = new CommercialPayoutStore($this);
        $store->process($payouts[0], 1, $actor, 'process failed settlement');
        $store->recordOutcome($payouts[0], 2, new CommercialPayoutOutcomeEvidence(
            CommercialPayoutState::Failed, 'provider.payout.failed', 400, 'INR', 'evidence.payout.failed',
        ), $actor, 'record failed settlement');

        $balance = (new CommercialSettlementBalanceReader)->read('provider.main', 'obligation.1');
        self::assertSame(0, $balance->reservedMinor);
        self::assertSame(0, $balance->settledMinor);
        self::assertSame(1000, $balance->outstandingMinor);
        self::assertSame('unsettled', $balance->status());
    }

    public function test_settlement_obligation_registration_is_idempotent_and_snapshot_is_complete(): void
    {
        $actor = CanonicalIdentifier::generate();
        $definition = new CommercialSettlementObligationDefinition(
            'provider.edge', 'obligation.edge', 'provider.beneficiary', 1250, 'INR',
        );
        $store = new CommercialSettlementObligationStore($this);
        $obligation = $store->register($definition, $actor, 'register edge settlement obligation');

        self::assertSame($obligation->value, $store->register(
            $definition, $actor, 'replay edge settlement obligation',
        )->value);
        self::assertSame([
            'obligation_id' => $obligation->value,
            'context_reference' => 'provider.edge',
            'obligation_reference' => 'obligation.edge',
            'beneficiary_reference' => 'provider.beneficiary',
            'amount_minor' => 1250,
            'currency' => 'INR',
        ], $store->snapshot($obligation));
    }

    public function test_settlement_obligation_rejects_conflicts_invalid_reasons_and_missing_snapshots(): void
    {
        $actor = CanonicalIdentifier::generate();
        $definition = new CommercialSettlementObligationDefinition(
            'provider.conflict', 'obligation.conflict', 'provider.beneficiary', 1250, 'INR',
        );
        $store = new CommercialSettlementObligationStore($this);
        $store->register($definition, $actor, 'register conflict baseline');

        $conflicting = new CommercialSettlementObligationDefinition(
            'provider.conflict', 'obligation.conflict', 'provider.other', 1250, 'INR',
        );
        $this->expectExceptionMessage('Commercial settlement obligation conflicts.');
        $store->register($conflicting, $actor, 'reject conflicting settlement');
    }

    public function test_settlement_obligation_rejects_invalid_reason_and_unknown_identity(): void
    {
        $actor = CanonicalIdentifier::generate();
        $definition = new CommercialSettlementObligationDefinition(
            'provider.reason', 'obligation.reason', 'provider.beneficiary', 1250, 'INR',
        );
        $store = new CommercialSettlementObligationStore($this);

        try {
            $store->register($definition, $actor, ' invalid reason');
            self::fail('An invalid settlement reason was accepted.');
        } catch (\InvalidArgumentException $exception) {
            self::assertSame('Commercial settlement reason is unavailable.', $exception->getMessage());
        }

        $this->expectExceptionMessage('Commercial settlement obligation is unavailable.');
        $store->snapshot(CanonicalIdentifier::generate());
    }

    /** @return array{CanonicalIdentifier,CanonicalIdentifier,list<CanonicalIdentifier>} */
    private function fixture(): array
    {
        $actor = CanonicalIdentifier::generate();
        $obligation = (new CommercialSettlementObligationStore($this))->register(
            new CommercialSettlementObligationDefinition(
                'provider.main', 'obligation.1', 'provider.beneficiary', 1000, 'INR',
            ), $actor, 'register settlement obligation');
        $store = new CommercialPayoutStore($this);
        $first = $store->initiate(new CommercialPayoutDefinition(
            'provider.main', 'provider.beneficiary', 'bank.method', 'INR',
            [['obligation_reference' => 'obligation.1', 'amount_minor' => 400]], 'payout.1',
        ), $actor, 'initiate first settlement');

        return [$actor, $obligation, [$first]];
    }
}

<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Authorization\AuthorityChangeGuard;
use App\Application\Commercial\CommercialAccountDefinition;
use App\Application\Commercial\CommercialAccountStore;
use App\Application\Commercial\CommercialChargebackExecutionDefinition;
use App\Application\Commercial\CommercialChargebackExecutionOutcomeEvidence;
use App\Application\Commercial\CommercialChargebackExecutionState;
use App\Application\Commercial\CommercialChargebackExecutionStore;
use App\Application\Commercial\CommercialInvoiceDefinition;
use App\Application\Commercial\CommercialInvoiceStore;
use App\Application\Commercial\CommercialPaymentAttemptDefinition;
use App\Application\Commercial\CommercialPaymentAttemptState;
use App\Application\Commercial\CommercialPaymentAttemptStore;
use App\Application\Commercial\CommercialPaymentOutcomeEvidence;
use App\Application\Commercial\CommercialRefundExecutionDefinition;
use App\Application\Commercial\CommercialRefundExecutionStore;
use App\Shared\Identity\CanonicalIdentifier;
use App\Shared\Security\SecurityChangeFence;
use DateTimeImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\TestCase;

final class CommercialChargebackExecutionTest extends TestCase implements AuthorityChangeGuard
{
    use DatabaseTransactions;

    public function verify(string $operation, ?CanonicalIdentifier $actor, array $before, array $after, string $reason): void
    {
        SecurityChangeFence::assertHeld();
        self::assertNotNull($actor);
        self::assertNotSame('', trim($reason));
    }

    public function test_records_a_distinct_chargeback_lifecycle_without_rewriting_the_payment(): void
    {
        [$actor, $payment] = $this->fixtures();
        $chargebacks = new CommercialChargebackExecutionStore($this);
        $chargeback = $chargebacks->initiate(new CommercialChargebackExecutionDefinition(
            'main-portal:direct', $payment, 500, 'INR', 'chargeback:one',
        ), $actor, 'record chargeback event');
        $chargebacks->process($chargeback, 1, $actor, 'process chargeback event');
        $chargebacks->recordOutcome($chargeback, 2, new CommercialChargebackExecutionOutcomeEvidence(
            CommercialChargebackExecutionState::Successful, 'provider:chargeback-one', 500, 'INR',
            'evidence:chargeback-one',
        ), $actor, 'record confirmed chargeback');

        self::assertSame(CommercialChargebackExecutionState::Successful->value,
            $chargebacks->snapshot($chargeback)['state']);
        self::assertSame(CommercialPaymentAttemptState::Successful->value,
            DB::table('commercial_payment_attempts')->where('id', $payment->value)->value('state'));
        self::assertSame(3, DB::table('commercial_chargeback_execution_history')
            ->where('chargeback_execution_id', $chargeback->value)->count());
    }

    public function test_chargeback_reservation_counts_existing_refunds_and_replays_safely(): void
    {
        [$actor, $payment] = $this->fixtures();
        (new CommercialRefundExecutionStore($this))->initiate(new CommercialRefundExecutionDefinition(
            'main-portal:direct', $payment, 1200, 'INR', 'refund:reserved-before-chargeback',
        ), $actor, 'reserve refund before chargeback');
        $chargebacks = new CommercialChargebackExecutionStore($this);

        try {
            $chargebacks->initiate(new CommercialChargebackExecutionDefinition(
                'main-portal:direct', $payment, 301, 'INR', 'chargeback:over-reserved',
            ), $actor, 'reject chargeback over shared payment balance');
            self::fail('A chargeback over the shared payment balance was accepted.');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('Commercial chargeback amount exceeds the available balance.', $exception->getMessage());
        }

        $definition = new CommercialChargebackExecutionDefinition(
            'main-portal:direct', $payment, 300, 'INR', 'chargeback:replay',
        );
        $first = $chargebacks->initiate($definition, $actor, 'reserve chargeback balance');
        self::assertSame($first->value, $chargebacks->initiate($definition, $actor, 'replay chargeback balance')->value);
    }

    /** @return array{CanonicalIdentifier,CanonicalIdentifier} */
    private function fixtures(): array
    {
        $actor = CanonicalIdentifier::generate();
        (new CommercialAccountStore($this))->register(new CommercialAccountDefinition(
            'commercial-account:chargeback-1', 'main-portal:direct',
        ), $actor, 'register chargeback account');
        $invoice = (new CommercialInvoiceStore($this))->createDraft(new CommercialInvoiceDefinition(
            'main-portal:direct', 'commercial-account:chargeback-1', 'INR',
            new DateTimeImmutable('2099-01-01T00:00:00+00:00'), [[
                'line_reference' => 'line:one', 'source_reference' => 'order:chargeback',
                'product_reference' => 'customer.base', 'product_version' => 1,
                'price_reference' => 'price:monthly', 'quantity' => 1, 'amount_minor' => 1500,
            ]],
        ), $actor, 'create chargeback invoice');
        (new CommercialInvoiceStore($this))->issue($invoice, 1, $actor, 'issue chargeback invoice');
        $payments = new CommercialPaymentAttemptStore($this);
        $payment = $payments->initiate(new CommercialPaymentAttemptDefinition(
            'main-portal:direct', $invoice, 'method:manual', 1500, 'INR', 'payment:chargeback-1',
        ), $actor, 'initiate chargeback payment');
        $payments->recordOutcome($payment, 1, new CommercialPaymentOutcomeEvidence(
            CommercialPaymentAttemptState::Successful, 'provider:chargeback-payment', 1500, 'INR',
            'evidence:chargeback-payment',
        ), $actor, 'confirm chargeback payment');

        return [$actor, $payment];
    }
}

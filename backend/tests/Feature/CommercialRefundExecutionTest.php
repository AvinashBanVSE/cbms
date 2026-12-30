<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Authorization\AuthorityChangeGuard;
use App\Application\Commercial\CommercialAccountDefinition;
use App\Application\Commercial\CommercialAccountStore;
use App\Application\Commercial\CommercialInvoiceDefinition;
use App\Application\Commercial\CommercialInvoiceStore;
use App\Application\Commercial\CommercialPaymentAttemptDefinition;
use App\Application\Commercial\CommercialPaymentAttemptState;
use App\Application\Commercial\CommercialPaymentAttemptStore;
use App\Application\Commercial\CommercialPaymentOutcomeEvidence;
use App\Application\Commercial\CommercialRefundExecutionDefinition;
use App\Application\Commercial\CommercialRefundExecutionOutcomeEvidence;
use App\Application\Commercial\CommercialRefundExecutionState;
use App\Application\Commercial\CommercialRefundExecutionStore;
use App\Shared\Identity\CanonicalIdentifier;
use App\Shared\Security\SecurityChangeFence;
use DateTimeImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\TestCase;

final class CommercialRefundExecutionTest extends TestCase implements AuthorityChangeGuard
{
    use DatabaseTransactions;

    public function verify(string $operation, ?CanonicalIdentifier $actor, array $before, array $after, string $reason): void
    {
        SecurityChangeFence::assertHeld();
        self::assertNotNull($actor);
        self::assertNotSame('', trim($reason));
    }

    public function test_partial_then_full_refund_preserves_payment_until_confirmed_full_refund(): void
    {
        [$actor, $payment] = $this->fixtures();
        $refunds = new CommercialRefundExecutionStore($this);
        $partial = $refunds->initiate(new CommercialRefundExecutionDefinition(
            'main-portal:direct', $payment, 500, 'INR', 'refund:partial',
        ), $actor, 'initiate partial refund');
        $refunds->process($partial, 1, $actor, 'process partial refund');
        $refunds->recordOutcome($partial, 2, new CommercialRefundExecutionOutcomeEvidence(
            CommercialRefundExecutionState::Successful, 'provider:refund-partial', 500, 'INR', 'evidence:refund-partial',
        ), $actor, 'confirm partial refund');
        self::assertSame(CommercialPaymentAttemptState::Successful->value,
            DB::table('commercial_payment_attempts')->where('id', $payment->value)->value('state'));

        $full = $refunds->initiate(new CommercialRefundExecutionDefinition(
            'main-portal:direct', $payment, 1000, 'INR', 'refund:remaining',
        ), $actor, 'initiate remaining refund');
        $refunds->recordOutcome($full, 1, new CommercialRefundExecutionOutcomeEvidence(
            CommercialRefundExecutionState::Successful, 'provider:refund-remaining', 1000, 'INR', 'evidence:refund-remaining',
        ), $actor, 'confirm remaining refund');
        self::assertSame(CommercialPaymentAttemptState::ReversedRefunded->value,
            DB::table('commercial_payment_attempts')->where('id', $payment->value)->value('state'));
        self::assertSame(5, DB::table('commercial_refund_execution_history')
            ->whereIn('refund_execution_id', [$partial->value, $full->value])->count());
    }

    public function test_refund_reservation_idempotency_and_cancellation_prevent_duplicate_effects(): void
    {
        [$actor, $payment] = $this->fixtures();
        $refunds = new CommercialRefundExecutionStore($this);
        $pending = $refunds->initiate(new CommercialRefundExecutionDefinition(
            'main-portal:direct', $payment, 1200, 'INR', 'refund:reserved',
        ), $actor, 'reserve refund');
        $same = $refunds->initiate(new CommercialRefundExecutionDefinition(
            'main-portal:direct', $payment, 1200, 'INR', 'refund:reserved',
        ), $actor, 'replay refund reservation');
        self::assertSame($pending->value, $same->value);
        try {
            $refunds->initiate(new CommercialRefundExecutionDefinition(
                'main-portal:direct', $payment, 301, 'INR', 'refund:over',
            ), $actor, 'reject reserved over-refund');
            self::fail('A reserved over-refund was accepted.');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('Commercial refund amount exceeds the refundable balance.', $exception->getMessage());
        }
        $refunds->cancel($pending, 1, $actor, 'cancel refund before execution');
        $retry = $refunds->initiate(new CommercialRefundExecutionDefinition(
            'main-portal:direct', $payment, 1200, 'INR', 'refund:retry',
        ), $actor, 'retry cancelled refund');
        self::assertNotSame($pending->value, $retry->value);
    }

    /** @return array{CanonicalIdentifier,CanonicalIdentifier} */
    private function fixtures(): array
    {
        $actor = CanonicalIdentifier::generate();
        (new CommercialAccountStore($this))->register(new CommercialAccountDefinition(
            'commercial-account:refund-1', 'main-portal:direct',
        ), $actor, 'register refund account');
        $invoice = (new CommercialInvoiceStore($this))->createDraft(new CommercialInvoiceDefinition(
            'main-portal:direct', 'commercial-account:refund-1', 'INR',
            new DateTimeImmutable('2099-01-01T00:00:00+00:00'), [[
                'line_reference' => 'line:one', 'source_reference' => 'order:refund',
                'product_reference' => 'customer.base', 'product_version' => 1,
                'price_reference' => 'price:monthly', 'quantity' => 1, 'amount_minor' => 1500,
            ]],
        ), $actor, 'create refund invoice');
        (new CommercialInvoiceStore($this))->issue($invoice, 1, $actor, 'issue refund invoice');
        $payments = new CommercialPaymentAttemptStore($this);
        $payment = $payments->initiate(new CommercialPaymentAttemptDefinition(
            'main-portal:direct', $invoice, 'method:manual', 1500, 'INR', 'payment:refund-1',
        ), $actor, 'initiate refund payment');
        $payments->recordOutcome($payment, 1, new CommercialPaymentOutcomeEvidence(
            CommercialPaymentAttemptState::Successful, 'provider:refund-payment', 1500, 'INR', 'evidence:refund-payment',
        ), $actor, 'confirm refund payment');

        return [$actor, $payment];
    }
}

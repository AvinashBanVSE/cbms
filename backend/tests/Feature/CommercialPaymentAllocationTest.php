<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Authorization\AuthorityChangeGuard;
use App\Application\Commercial\CommercialAccountDefinition;
use App\Application\Commercial\CommercialAccountStore;
use App\Application\Commercial\CommercialInvoiceDefinition;
use App\Application\Commercial\CommercialInvoiceStore;
use App\Application\Commercial\CommercialPaymentAllocationStore;
use App\Application\Commercial\CommercialPaymentAttemptDefinition;
use App\Application\Commercial\CommercialPaymentAttemptState;
use App\Application\Commercial\CommercialPaymentAttemptStore;
use App\Application\Commercial\CommercialPaymentOutcomeEvidence;
use App\Shared\Identity\CanonicalIdentifier;
use App\Shared\Security\SecurityChangeFence;
use DateTimeImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\TestCase;

final class CommercialPaymentAllocationTest extends TestCase implements AuthorityChangeGuard
{
    use DatabaseTransactions;

    public function verify(string $operation, ?CanonicalIdentifier $actor, array $before, array $after, string $reason): void
    {
        SecurityChangeFence::assertHeld();
        self::assertNotNull($actor);
        self::assertNotSame('', trim($reason));
    }

    public function test_allocates_successful_payments_atomically_and_closes_the_invoice_only_at_full_total(): void
    {
        [$actor, $invoice] = $this->fixtures();
        $payments = new CommercialPaymentAttemptStore($this);
        $allocation = new CommercialPaymentAllocationStore($this);
        $first = $this->successfulPayment($payments, $actor, $invoice, 1000, 'payment:allocation-1');
        $allocation->allocate($first, $invoice, 1000, $actor, 'allocate first payment');
        self::assertSame('partially_paid', DB::table('commercial_invoices')->where('id', $invoice->value)->value('state'));

        $second = $this->successfulPayment($payments, $actor, $invoice, 500, 'payment:allocation-2');
        $allocation->allocate($second, $invoice, 500, $actor, 'allocate final payment');
        self::assertSame('paid', DB::table('commercial_invoices')->where('id', $invoice->value)->value('state'));
        self::assertSame(2, DB::table('commercial_payment_allocations')->where('invoice_id', $invoice->value)->count());
    }

    public function test_rejects_duplicate_and_overallocation(): void
    {
        [$actor, $invoice] = $this->fixtures();
        $payments = new CommercialPaymentAttemptStore($this);
        $allocation = new CommercialPaymentAllocationStore($this);
        $first = $this->successfulPayment($payments, $actor, $invoice, 1000, 'payment:allocation-first');
        $allocation->allocate($first, $invoice, 1000, $actor, 'allocate first payment');
        $attempt = $this->successfulPayment($payments, $actor, $invoice, 600, 'payment:allocation-over');
        try {
            $allocation->allocate($attempt, $invoice, 600, $actor, 'reject over-allocation');
            self::fail('An over-allocation was accepted.');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('Commercial invoice allocation exceeds its payable total.', $exception->getMessage());
        }
        $allocation->allocate($attempt, $invoice, 500, $actor, 'allocate exact invoice total');
        $this->expectExceptionMessage('already allocated');
        $allocation->allocate($attempt, $invoice, 1, $actor, 'reject duplicate allocation');
    }

    /** @return array{CanonicalIdentifier,CanonicalIdentifier} */
    private function fixtures(): array
    {
        $actor = CanonicalIdentifier::generate();
        (new CommercialAccountStore($this))->register(new CommercialAccountDefinition(
            'commercial-account:allocation-1', 'main-portal:direct',
        ), $actor, 'register allocation account');
        $invoice = (new CommercialInvoiceStore($this))->createDraft(new CommercialInvoiceDefinition(
            'main-portal:direct', 'commercial-account:allocation-1', 'INR',
            new DateTimeImmutable('2099-01-01T00:00:00+00:00'), [[
                'line_reference' => 'line:one', 'source_reference' => 'order:one',
                'product_reference' => 'customer.base', 'product_version' => 1,
                'price_reference' => 'price:monthly', 'quantity' => 1, 'amount_minor' => 1500,
            ]],
        ), $actor, 'create allocation invoice');
        (new CommercialInvoiceStore($this))->issue($invoice, 1, $actor, 'issue allocation invoice');

        return [$actor, $invoice];
    }

    private function successfulPayment(CommercialPaymentAttemptStore $payments, CanonicalIdentifier $actor,
        CanonicalIdentifier $invoice, int $amount, string $key): CanonicalIdentifier
    {
        $attempt = $payments->initiate(new CommercialPaymentAttemptDefinition(
            'main-portal:direct', $invoice, 'method:manual', $amount, 'INR', $key,
        ), $actor, 'initiate allocation payment');
        $payments->recordOutcome($attempt, 1, new CommercialPaymentOutcomeEvidence(
            CommercialPaymentAttemptState::Successful, 'provider:'.$key, $amount, 'INR', 'evidence:'.$key,
        ), $actor, 'record allocation payment outcome');

        return $attempt;
    }
}

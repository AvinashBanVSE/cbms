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
use App\Shared\Identity\CanonicalIdentifier;
use App\Shared\Security\SecurityChangeFence;
use DateTimeImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\TestCase;

final class CommercialPaymentAttemptTest extends TestCase implements AuthorityChangeGuard
{
    use DatabaseTransactions;

    public function verify(string $operation, ?CanonicalIdentifier $actor, array $before, array $after, string $reason): void
    {
        SecurityChangeFence::assertHeld();
        self::assertNotNull($actor);
        self::assertNotSame('', trim($reason));
    }

    public function test_keeps_attempt_and_invoice_states_separate_until_authoritative_outcome(): void
    {
        [$actor, $invoice] = $this->fixtures();
        $store = new CommercialPaymentAttemptStore($this);
        $definition = new CommercialPaymentAttemptDefinition('main-portal:direct', $invoice, 'method:manual',
            1500, 'INR', 'payment:key-1');
        $attempt = $store->initiate($definition, $actor, 'initiate reviewed payment attempt');
        self::assertSame('initiated', $store->snapshot($attempt)['state']);
        self::assertSame($attempt->value, $store->initiate($definition, $actor, 'replay same payment attempt')->value);
        self::assertSame(2, $store->markProcessing($attempt, 1, $actor, 'begin payment processing'));
        self::assertSame(3, $store->recordOutcome($attempt, 2, new CommercialPaymentOutcomeEvidence(
            CommercialPaymentAttemptState::Successful, 'provider:payment-1', 1500, 'INR', 'evidence:payment-1',
        ), $actor, 'record verified payment outcome'));
        self::assertSame('successful', $store->snapshot($attempt)['state']);
        self::assertSame('open', DB::table('commercial_invoices')->where('id', $invoice->value)->value('state'));
    }

    public function test_rejects_mismatched_outcome_evidence_and_conflicting_idempotency(): void
    {
        [$actor, $invoice] = $this->fixtures();
        $store = new CommercialPaymentAttemptStore($this);
        $definition = new CommercialPaymentAttemptDefinition('main-portal:direct', $invoice, 'method:manual',
            1500, 'INR', 'payment:key-2');
        $attempt = $store->initiate($definition, $actor, 'initiate second payment attempt');
        try {
            $store->initiate(new CommercialPaymentAttemptDefinition('main-portal:direct', $invoice, 'method:manual',
                1000, 'INR', 'payment:key-2'), $actor, 'reject conflicting retry');
            self::fail('A conflicting payment idempotency key was accepted.');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('Commercial payment idempotency key conflicts.', $exception->getMessage());
        }
        $this->expectExceptionMessage('outcome is unavailable');
        $store->recordOutcome($attempt, 1, new CommercialPaymentOutcomeEvidence(
            CommercialPaymentAttemptState::Successful, 'provider:payment-2', 1000, 'INR', 'evidence:payment-2',
        ), $actor, 'reject mismatched payment evidence');
    }

    /** @return array{CanonicalIdentifier,CanonicalIdentifier} */
    private function fixtures(): array
    {
        $actor = CanonicalIdentifier::generate();
        (new CommercialAccountStore($this))->register(new CommercialAccountDefinition(
            'commercial-account:payment-1', 'main-portal:direct',
        ), $actor, 'register payment commercial account');
        $invoice = (new CommercialInvoiceStore($this))->createDraft(new CommercialInvoiceDefinition(
            'main-portal:direct', 'commercial-account:payment-1', 'INR',
            new DateTimeImmutable('2099-01-01T00:00:00+00:00'), [[
                'line_reference' => 'line:one', 'source_reference' => 'order:one',
                'product_reference' => 'customer.base', 'product_version' => 1,
                'price_reference' => 'price:monthly', 'quantity' => 1, 'amount_minor' => 1500,
            ]],
        ), $actor, 'create payment invoice');
        (new CommercialInvoiceStore($this))->issue($invoice, 1, $actor, 'issue payment invoice');

        return [$actor, $invoice];
    }
}

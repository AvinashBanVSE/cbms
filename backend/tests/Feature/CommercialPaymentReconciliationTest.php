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
use App\Application\Commercial\CommercialPaymentReconciliationDefinition;
use App\Application\Commercial\CommercialPaymentReconciliationStore;
use App\Shared\Identity\CanonicalIdentifier;
use App\Shared\Security\SecurityChangeFence;
use DateTimeImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

final class CommercialPaymentReconciliationTest extends TestCase implements AuthorityChangeGuard
{
    use DatabaseTransactions;

    public function verify(string $operation, ?CanonicalIdentifier $actor, array $before, array $after, string $reason): void
    {
        SecurityChangeFence::assertHeld();
        self::assertNotNull($actor);
        self::assertNotSame('', trim($reason));
    }

    public function test_reconciliation_records_a_matched_invoice_payment_allocation_snapshot(): void
    {
        [$actor, $invoice, $payment] = $this->fixtures();
        $payments = new CommercialPaymentAttemptStore($this);
        $attempt = $payments->initiate(new CommercialPaymentAttemptDefinition(
            'main-portal:direct', $invoice, 'method:manual', 1500, 'INR', 'payment:reconciliation-matched',
        ), $actor, 'initiate reconciliation payment');
        $payments->recordOutcome($attempt, 1, new CommercialPaymentOutcomeEvidence(
            CommercialPaymentAttemptState::Successful, 'provider:reconciliation-matched', 1500, 'INR',
            'evidence:reconciliation-matched',
        ), $actor, 'confirm reconciliation payment');
        (new CommercialPaymentAllocationStore($this))->allocate($attempt, $invoice, 1500, $actor,
            'allocate reconciliation payment');

        $reconciliations = new CommercialPaymentReconciliationStore($this);
        $reconciliation = $reconciliations->reconcileInvoice(new CommercialPaymentReconciliationDefinition(
            'main-portal:direct', $invoice, 'reconciliation:matched',
        ), $actor, 'reconcile matched invoice');
        $report = $reconciliations->report($reconciliation);
        self::assertSame('matched', $report['outcome']);
        self::assertSame(1500, $report['allocated_total_minor']);
        self::assertSame([], $report['exceptions']);
    }

    public function test_unresolved_payment_is_recorded_as_uncertain_and_replay_is_idempotent(): void
    {
        [$actor, $invoice, $payment] = $this->fixtures();
        (new CommercialPaymentAttemptStore($this))->initiate(new CommercialPaymentAttemptDefinition(
            'main-portal:direct', $invoice, 'method:manual', 1500, 'INR', 'payment:reconciliation-uncertain',
        ), $actor, 'initiate unresolved payment');
        $reconciliations = new CommercialPaymentReconciliationStore($this);
        $definition = new CommercialPaymentReconciliationDefinition(
            'main-portal:direct', $invoice, 'reconciliation:uncertain',
        );
        $first = $reconciliations->reconcileInvoice($definition, $actor, 'record unresolved payment');
        $second = $reconciliations->reconcileInvoice($definition, $actor, 'replay unresolved payment');
        self::assertSame($first->value, $second->value);
        self::assertSame('uncertain', $reconciliations->report($first)['outcome']);
    }

    /** @return array{CanonicalIdentifier,CanonicalIdentifier,CanonicalIdentifier} */
    private function fixtures(): array
    {
        $actor = CanonicalIdentifier::generate();
        $account = (new CommercialAccountStore($this))->register(new CommercialAccountDefinition(
            'commercial-account:reconciliation-1', 'main-portal:direct',
        ), $actor, 'register reconciliation account');
        $invoice = (new CommercialInvoiceStore($this))->createDraft(new CommercialInvoiceDefinition(
            'main-portal:direct', 'commercial-account:reconciliation-1', 'INR',
            new DateTimeImmutable('2099-01-01T00:00:00+00:00'), [[
                'line_reference' => 'line:one', 'source_reference' => 'order:reconciliation',
                'product_reference' => 'customer.base', 'product_version' => 1,
                'price_reference' => 'price:monthly', 'quantity' => 1, 'amount_minor' => 1500,
            ]],
        ), $actor, 'create reconciliation invoice');
        (new CommercialInvoiceStore($this))->issue($invoice, 1, $actor, 'issue reconciliation invoice');

        return [$actor, $invoice, $account];
    }
}

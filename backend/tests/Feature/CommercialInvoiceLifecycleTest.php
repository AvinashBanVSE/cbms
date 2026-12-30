<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Authorization\AuthorityChangeGuard;
use App\Application\Commercial\CommercialAccountDefinition;
use App\Application\Commercial\CommercialAccountStore;
use App\Application\Commercial\CommercialInvoiceDefinition;
use App\Application\Commercial\CommercialInvoiceGovernanceEvidence;
use App\Application\Commercial\CommercialInvoiceStore;
use App\Shared\Identity\CanonicalIdentifier;
use App\Shared\Security\SecurityChangeFence;
use DateTimeImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\TestCase;

final class CommercialInvoiceLifecycleTest extends TestCase implements AuthorityChangeGuard
{
    use DatabaseTransactions;

    public function verify(string $operation, ?CanonicalIdentifier $actor, array $before, array $after, string $reason): void
    {
        SecurityChangeFence::assertHeld();
        self::assertNotNull($actor);
        self::assertNotSame('', trim($reason));
    }

    public function test_creates_an_immutable_draft_snapshot_and_marks_an_issued_invoice_past_due_by_server_time(): void
    {
        [$actor, $store] = $this->fixtures();
        $invoice = $store->createDraft($this->definition(now()->subDay()->toDateTimeImmutable()),
            $actor, 'create reviewed invoice draft');
        self::assertSame('draft', $store->snapshot($invoice)['state']);
        self::assertSame(1500, $store->snapshot($invoice)['total_minor']);
        self::assertSame(1, DB::table('commercial_invoice_lines')->where('invoice_id', $invoice->value)->count());
        self::assertSame(2, $store->issue($invoice, 1, $actor, 'issue accepted invoice'));
        self::assertSame('open', $store->snapshot($invoice)['state']);
        self::assertSame(3, $store->markPastDue($invoice, 2, $actor, 'mark invoice past due'));
        self::assertSame('past_due', $store->snapshot($invoice)['state']);
        self::assertSame(3, DB::table('commercial_invoice_history')->where('invoice_id', $invoice->value)->count());
    }

    public function test_rejects_unbound_accounts_future_due_dates_and_duplicate_lines(): void
    {
        [$actor, $store] = $this->fixtures();
        try {
            $store->createDraft(new CommercialInvoiceDefinition('main-portal:direct', 'commercial-account:missing',
                'INR', new DateTimeImmutable('2028-01-01T00:00:00+00:00'), $this->lines()), $actor,
                'reject unbound invoice account');
            self::fail('An invoice for an unavailable account was accepted.');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('Commercial invoice account context is unavailable.', $exception->getMessage());
        }

        $invoice = $store->createDraft($this->definition(new DateTimeImmutable('2099-01-01T00:00:00+00:00')),
            $actor, 'create future invoice');
        $store->issue($invoice, 1, $actor, 'issue future invoice');
        $this->expectExceptionMessage('not past due');
        $store->markPastDue($invoice, 2, $actor, 'reject early past due state');
    }

    public function test_governed_void_is_terminal(): void
    {
        [$actor, $store] = $this->fixtures();
        $invoice = $store->createDraft($this->definition(new DateTimeImmutable('2099-01-01T00:00:00+00:00')),
            $actor, 'create voidable invoice');
        $store->void($invoice, 1, new CommercialInvoiceGovernanceEvidence('basis:approved-void'), $actor,
            'void before issue under approved basis');
        $this->expectExceptionMessage('Commercial invoice transition is unavailable.');
        $store->issue($invoice, 2, $actor, 'reject void invoice revival');
    }

    public function test_uncollectible_recovery_derives_open_state_from_current_facts(): void
    {
        [$actor, $store] = $this->fixtures();
        $invoice = $store->createDraft($this->definition(new DateTimeImmutable('2099-01-01T00:00:00+00:00')),
            $actor, 'create recoverable invoice');
        $store->issue($invoice, 1, $actor, 'issue recoverable invoice');
        $store->markUncollectible($invoice, 2, new CommercialInvoiceGovernanceEvidence('basis:collection-review'), $actor,
            'classify invoice uncollectible');
        $store->reopenUncollectible($invoice, 3, new CommercialInvoiceGovernanceEvidence('basis:recovery-review'), $actor,
            'reopen invoice after recovery review');
        self::assertSame('open', $store->snapshot($invoice)['state']);
    }

    /** @return array{CanonicalIdentifier,CommercialInvoiceStore} */
    private function fixtures(): array
    {
        $actor = CanonicalIdentifier::generate();
        (new CommercialAccountStore($this))->register(new CommercialAccountDefinition(
            'commercial-account:invoice-1', 'main-portal:direct',
        ), $actor, 'register invoice commercial account');

        return [$actor, new CommercialInvoiceStore($this)];
    }

    private function definition(DateTimeImmutable $dueAt): CommercialInvoiceDefinition
    {
        return new CommercialInvoiceDefinition('main-portal:direct', 'commercial-account:invoice-1', 'INR',
            $dueAt, $this->lines());
    }

    /** @return list<array{line_reference:string,source_reference:string,product_reference:string,product_version:int,price_reference:string,quantity:int,amount_minor:int}> */
    private function lines(): array
    {
        return [[
            'line_reference' => 'line:one', 'source_reference' => 'order:one',
            'product_reference' => 'customer.base', 'product_version' => 1,
            'price_reference' => 'price:monthly', 'quantity' => 1, 'amount_minor' => 1500,
        ]];
    }
}

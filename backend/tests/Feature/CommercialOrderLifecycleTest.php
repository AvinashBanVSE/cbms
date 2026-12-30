<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Authorization\AuthorityChangeGuard;
use App\Application\Commercial\CommercialAccountDefinition;
use App\Application\Commercial\CommercialAccountStore;
use App\Application\Commercial\CommercialOrderDefinition;
use App\Application\Commercial\CommercialOrderExecutionEvidence;
use App\Application\Commercial\CommercialOrderFailureEvidence;
use App\Application\Commercial\CommercialOrderState;
use App\Application\Commercial\CommercialOrderStore;
use App\Shared\Identity\CanonicalIdentifier;
use App\Shared\Security\SecurityChangeFence;
use DateTimeImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\TestCase;

final class CommercialOrderLifecycleTest extends TestCase implements AuthorityChangeGuard
{
    use DatabaseTransactions;

    public function verify(string $operation, ?CanonicalIdentifier $actor, array $before, array $after, string $reason): void
    {
        SecurityChangeFence::assertHeld();
        self::assertNotNull($actor);
        self::assertNotSame('', trim($reason));
    }

    public function test_order_requires_exact_terms_execution_evidence_before_completion(): void
    {
        [$actor, $definition] = $this->definition();
        $orders = new CommercialOrderStore($this);
        $order = $orders->createDraft($definition, $actor, 'create commercial order');
        self::assertSame(CommercialOrderState::Draft->value, $orders->snapshot($order)['state']);
        $orders->submit($order, 1, $actor, 'submit commercial order');

        try {
            $orders->complete($order, 2, new CommercialOrderExecutionEvidence(
                'subscription.change', str_repeat('0', 64), 'result:wrong-terms',
            ), $actor, 'reject changed order terms');
            self::fail('Changed order terms completed the order.');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('Commercial order execution evidence is unavailable.', $exception->getMessage());
        }
        $orders->complete($order, 2, new CommercialOrderExecutionEvidence(
            'subscription.change', $definition->termsFingerprint, 'result:subscription-change',
        ), $actor, 'complete executed order');
        self::assertSame(CommercialOrderState::Completed->value,
            DB::table('commercial_orders')->where('id', $order->value)->value('state'));
        self::assertSame(3, DB::table('commercial_order_history')->where('order_id', $order->value)->count());
    }

    public function test_pending_order_can_cancel_or_expire_but_terminal_orders_cannot_revive(): void
    {
        [$actor, $definition] = $this->definition();
        $orders = new CommercialOrderStore($this);
        $cancelled = $orders->createDraft($definition, $actor, 'create cancellable order');
        $orders->submit($cancelled, 1, $actor, 'submit cancellable order');
        $orders->cancel($cancelled, 2, $actor, 'cancel before execution');
        $this->expectExceptionMessage('Commercial order transition is unavailable.');
        $orders->submit($cancelled, 3, $actor, 'reject terminal revival');
    }

    public function test_pending_order_expires_only_after_its_expiry_cutoff(): void
    {
        [$actor, $definition] = $this->definition('order:expiry', new DateTimeImmutable('2000-01-01T00:00:00+00:00'));
        $orders = new CommercialOrderStore($this);
        $order = $orders->createDraft($definition, $actor, 'create expiring order');
        $orders->submit($order, 1, $actor, 'submit expiring order');
        $orders->expire($order, 2, $actor, 'expire after cutoff');
        self::assertSame(CommercialOrderState::Expired->value,
            DB::table('commercial_orders')->where('id', $order->value)->value('state'));
        self::assertSame(3, DB::table('commercial_order_history')->where('order_id', $order->value)->count());
    }

    public function test_order_idempotency_replays_the_same_order_and_rejects_conflicting_terms(): void
    {
        [$actor, $definition] = $this->definition('order:idempotency');
        $orders = new CommercialOrderStore($this);
        $created = $orders->createDraft($definition, $actor, 'create idempotent order');

        self::assertSame($created->value, $orders->createDraft($definition, $actor, 'replay idempotent order')->value);

        $conflicting = new CommercialOrderDefinition(
            $definition->contextReference,
            $definition->commercialAccountReference,
            'customer:other',
            $definition->operationReference,
            $definition->acceptedTerms,
            $definition->effectiveAt,
            $definition->expiresAt,
            $definition->idempotencyKey,
        );

        $this->expectExceptionMessage('Commercial order idempotency key conflicts.');
        $orders->createDraft($conflicting, $actor, 'reject conflicting idempotent order');
    }

    public function test_order_idempotency_rejects_conflicting_account_operation_and_terms(): void
    {
        [$actor, $definition] = $this->definition('order:idempotency-conflicts');
        $accounts = new CommercialAccountStore($this);
        $accounts->register(new CommercialAccountDefinition('commercial-account:order-2', 'main-portal:direct'),
            $actor, 'register second order account');
        $orders = new CommercialOrderStore($this);
        $orders->createDraft($definition, $actor, 'create conflict baseline');

        $conflictingAccount = new CommercialOrderDefinition(
            $definition->contextReference,
            'commercial-account:order-2',
            $definition->subjectReference,
            $definition->operationReference,
            $definition->acceptedTerms,
            $definition->effectiveAt,
            $definition->expiresAt,
            $definition->idempotencyKey,
        );
        try {
            $orders->createDraft($conflictingAccount, $actor, 'reject conflicting account');
            self::fail('A conflicting commercial account was accepted.');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('Commercial order idempotency key conflicts.', $exception->getMessage());
        }

        $conflictingOperation = new CommercialOrderDefinition(
            $definition->contextReference,
            $definition->commercialAccountReference,
            $definition->subjectReference,
            'subscription.cancel',
            $definition->acceptedTerms,
            $definition->effectiveAt,
            $definition->expiresAt,
            $definition->idempotencyKey,
        );
        try {
            $orders->createDraft($conflictingOperation, $actor, 'reject conflicting operation');
            self::fail('A conflicting commercial operation was accepted.');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('Commercial order idempotency key conflicts.', $exception->getMessage());
        }

        $conflictingTerms = new CommercialOrderDefinition(
            $definition->contextReference,
            $definition->commercialAccountReference,
            $definition->subjectReference,
            $definition->operationReference,
            ['product_reference' => 'customer.base', 'product_version' => 2, 'change' => 'upgrade'],
            $definition->effectiveAt,
            $definition->expiresAt,
            $definition->idempotencyKey,
        );
        $this->expectExceptionMessage('Commercial order idempotency key conflicts.');
        $orders->createDraft($conflictingTerms, $actor, 'reject conflicting terms');
    }

    public function test_pending_order_can_record_failure_evidence(): void
    {
        [$actor, $definition] = $this->definition('order:failure');
        $orders = new CommercialOrderStore($this);
        $order = $orders->createDraft($definition, $actor, 'create failing order');
        $orders->submit($order, 1, $actor, 'submit failing order');

        self::assertSame(3, $orders->fail($order, 2,
            new CommercialOrderFailureEvidence('provider.failure.1'), $actor, 'record failed order'));
        self::assertSame(CommercialOrderState::Failed->value, $orders->snapshot($order)['state']);
        self::assertSame('provider.failure.1', DB::table('commercial_orders')->where('id', $order->value)
            ->value('terminal_evidence_reference'));
    }

    public function test_pending_order_cannot_expire_before_its_cutoff(): void
    {
        [$actor, $definition] = $this->definition('order:not-yet-expired', new DateTimeImmutable('2099-01-01T00:00:00+00:00'));
        $orders = new CommercialOrderStore($this);
        $order = $orders->createDraft($definition, $actor, 'create future order');
        $orders->submit($order, 1, $actor, 'submit future order');

        $this->expectExceptionMessage('Commercial order is not eligible for expiry.');
        $orders->expire($order, 2, $actor, 'reject premature expiry');
    }

    public function test_order_rejects_missing_accounts_invalid_reasons_and_missing_snapshots(): void
    {
        $actor = CanonicalIdentifier::generate();
        $missingAccount = new CommercialOrderDefinition(
            'main-portal:direct', 'commercial-account:missing', 'customer:one', 'subscription.change',
            ['product_reference' => 'customer.base'], new DateTimeImmutable('2099-01-01T00:00:00+00:00'), null,
            'order:missing-account',
        );
        $orders = new CommercialOrderStore($this);

        try {
            $orders->createDraft($missingAccount, $actor, 'reject missing account');
            self::fail('A missing commercial account was accepted.');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('Commercial order account is unavailable.', $exception->getMessage());
        }

        [$actor, $definition] = $this->definition('order:invalid-reason');
        try {
            $orders->createDraft($definition, $actor, ' invalid reason');
            self::fail('An invalid commercial order reason was accepted.');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('Commercial order reason is unavailable.', $exception->getMessage());
        }

        $this->expectExceptionMessage('Commercial order is unavailable.');
        $orders->snapshot(CanonicalIdentifier::generate());
    }

    public function test_order_transition_requires_the_current_revision(): void
    {
        [$actor, $definition] = $this->definition('order:revision');
        $orders = new CommercialOrderStore($this);
        $order = $orders->createDraft($definition, $actor, 'create revision order');

        $this->expectExceptionMessage('Commercial order is unavailable for transition.');
        $orders->submit($order, 2, $actor, 'reject stale order revision');
    }

    /** @return array{CanonicalIdentifier,CommercialOrderDefinition} */
    private function definition(string $key = 'order:one', ?DateTimeImmutable $expiresAt = null): array
    {
        $actor = CanonicalIdentifier::generate();
        (new CommercialAccountStore($this))->register(new CommercialAccountDefinition(
            'commercial-account:order-1', 'main-portal:direct',
        ), $actor, 'register order account');
        $definition = new CommercialOrderDefinition(
            'main-portal:direct', 'commercial-account:order-1', 'customer:one', 'subscription.change',
            ['product_reference' => 'customer.base', 'product_version' => 1, 'change' => 'upgrade'],
            $expiresAt === null ? new DateTimeImmutable('2099-01-01T00:00:00+00:00')
                : new DateTimeImmutable('1999-01-01T00:00:00+00:00'), $expiresAt,
            $key,
        );

        return [$actor, $definition];
    }
}

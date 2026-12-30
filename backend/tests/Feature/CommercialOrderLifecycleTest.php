<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Authorization\AuthorityChangeGuard;
use App\Application\Commercial\CommercialAccountDefinition;
use App\Application\Commercial\CommercialAccountStore;
use App\Application\Commercial\CommercialOrderDefinition;
use App\Application\Commercial\CommercialOrderExecutionEvidence;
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

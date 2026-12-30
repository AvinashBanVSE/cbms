<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Authorization\AuthorityChangeGuard;
use App\Application\Commercial\CommercialAccountDefinition;
use App\Application\Commercial\CommercialAccountStore;
use App\Application\Commercial\CommercialCatalogueDefinition;
use App\Application\Commercial\CommercialCatalogueDefinitionStore;
use App\Application\Commercial\CommercialCatalogueRecordState;
use App\Application\Commercial\CommercialCatalogueRecordType;
use App\Application\Commercial\CommercialCatalogueVersionState;
use App\Application\Commercial\CommercialOrderStore;
use App\Application\Commercial\CommercialSubscriptionChangeDefinition;
use App\Application\Commercial\CommercialSubscriptionChangeStore;
use App\Application\Commercial\CommercialSubscriptionChangeType;
use App\Application\Commercial\CommercialSubscriptionDefinition;
use App\Application\Commercial\CommercialSubscriptionFamily;
use App\Application\Commercial\CommercialSubscriptionState;
use App\Application\Commercial\CommercialSubscriptionStore;
use App\Shared\Identity\CanonicalIdentifier;
use App\Shared\Security\SecurityChangeFence;
use DateTimeImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\TestCase;

final class CommercialSubscriptionChangeStoreTest extends TestCase implements AuthorityChangeGuard
{
    use DatabaseTransactions;

    public function verify(string $operation, ?CanonicalIdentifier $actor, array $before, array $after, string $reason): void
    {
        SecurityChangeFence::assertHeld();
        self::assertNotNull($actor);
        self::assertNotSame('', trim($reason));
    }

    public function test_binds_upgrade_to_the_existing_order_lifecycle_and_replays_idempotently(): void
    {
        [$actor, $subscription] = $this->activeSubscription();
        $changes = new CommercialSubscriptionChangeStore(new CommercialOrderStore($this));
        $definition = new CommercialSubscriptionChangeDefinition(
            $subscription, CommercialSubscriptionChangeType::Upgrade,
            ['product_reference' => 'customer.pro', 'product_version' => 2],
            new DateTimeImmutable('2028-07-01T00:00:00+00:00'), null, 'subscription-change:upgrade-1',
        );

        $order = $changes->createDraft($definition, $actor, 'schedule approved subscription upgrade');
        self::assertSame($order->value, $changes->createDraft($definition, $actor,
            'replay subscription upgrade')->value);
        self::assertSame('subscription.upgrade', DB::table('commercial_orders')->where('id', $order->value)
            ->value('operation_reference'));
        self::assertSame($subscription->value, DB::table('commercial_orders')->where('id', $order->value)
            ->value('accepted_terms->current_subscription_id'));
        self::assertSame('active', DB::table('commercial_subscriptions')->where('id', $subscription->value)->value('state'));
    }

    public function test_rejects_terminal_subscription_sources(): void
    {
        [$actor, $subscription] = $this->activeSubscription();
        $subscriptions = new CommercialSubscriptionStore($this);
        $subscriptions->transition($subscription, 2, CommercialSubscriptionState::Cancelled, $actor,
            'cancel source subscription');
        $changes = new CommercialSubscriptionChangeStore(new CommercialOrderStore($this));

        try {
            $changes->createDraft(new CommercialSubscriptionChangeDefinition(
                $subscription, CommercialSubscriptionChangeType::Amendment, ['terms_reference' => 'new'],
                new DateTimeImmutable('2028-07-01T00:00:00+00:00'), null, 'subscription-change:terminal',
            ), $actor, 'reject terminal source amendment');
            self::fail('A terminal subscription accepted a change.');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('Terminal commercial subscription cannot be changed.', $exception->getMessage());
        }
    }

    public function test_rejects_cancellation_before_the_current_term_end(): void
    {
        [$actor, $active] = $this->activeSubscription();
        $changes = new CommercialSubscriptionChangeStore(new CommercialOrderStore($this));
        try {
            $changes->createDraft(new CommercialSubscriptionChangeDefinition(
                $active, CommercialSubscriptionChangeType::Cancellation, ['reason_reference' => 'approved'],
                new DateTimeImmutable('2028-06-01T00:00:00+00:00'), null, 'subscription-change:early-cancel',
            ), $actor, 'reject early cancellation');
            self::fail('An early cancellation was accepted.');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('Commercial cancellation cannot precede the current term end.', $exception->getMessage());
        }
    }

    /** @return array{CanonicalIdentifier,CanonicalIdentifier} */
    private function activeSubscription(string $accountReference = 'commercial-account:customer-1',
        string $subjectReference = 'organization:customer-1'): array
    {
        $actor = CanonicalIdentifier::generate();
        $catalogue = new CommercialCatalogueDefinitionStore($this);
        $version = $catalogue->registerDraft(new CommercialCatalogueDefinition(
            CommercialCatalogueRecordType::Product, 'customer.base', 1,
            ['family' => 'customer', 'module_references' => [], 'entitlement_references' => [],
                'capacity_references' => [], 'compatibility_references' => [], 'allowed_addon_types' => [],
                'restriction_references' => [], 'override_references' => []],
        ), $actor, 'register change test product');
        $catalogue->transitionVersion($version, 1, CommercialCatalogueVersionState::Published, $actor,
            'publish change test product');
        $catalogueIdValue = DB::table('commercial_catalogues')
            ->where('stable_reference', 'customer.base')->value('id');
        self::assertIsString($catalogueIdValue);
        $catalogueId = CanonicalIdentifier::fromString($catalogueIdValue);
        $catalogue->transitionCatalogue($catalogueId, CommercialCatalogueRecordState::Active, $actor,
            'activate change test product');
        (new CommercialAccountStore($this))->register(new CommercialAccountDefinition(
            $accountReference, 'main-portal:direct',
        ), $actor, 'register change test account');
        $subscription = (new CommercialSubscriptionStore($this))->createPending(new CommercialSubscriptionDefinition(
            CommercialSubscriptionFamily::Customer, $subjectReference, $accountReference, 'customer.base', 1,
            ['price_reference' => 'approved.price.v1', 'policy_reference' => 'approved.policy.v1'],
            new DateTimeImmutable('2028-01-01T00:00:00+00:00'), new DateTimeImmutable('2028-12-31T00:00:00+00:00'),
        ), $actor, 'create change test subscription');
        (new CommercialSubscriptionStore($this))->transition($subscription, 1, CommercialSubscriptionState::Active,
            $actor, 'activate change test subscription');

        return [$actor, $subscription];
    }
}

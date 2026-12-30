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
use App\Application\Commercial\CommercialSubscriptionDefinition;
use App\Application\Commercial\CommercialSubscriptionFamily;
use App\Application\Commercial\CommercialSubscriptionRenewalDefinition;
use App\Application\Commercial\CommercialSubscriptionState;
use App\Application\Commercial\CommercialSubscriptionStore;
use App\Shared\Identity\CanonicalIdentifier;
use App\Shared\Security\SecurityChangeFence;
use DateTimeImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\TestCase;

final class CommercialSubscriptionLifecycleTest extends TestCase implements AuthorityChangeGuard
{
    use DatabaseTransactions;

    /** @var list<string> */
    private array $operations = [];

    public function verify(string $operation, ?CanonicalIdentifier $actor, array $before, array $after, string $reason): void
    {
        SecurityChangeFence::assertHeld();
        self::assertNotNull($actor);
        self::assertNotSame('', trim($reason));
        $this->operations[] = $operation;
    }

    public function test_creates_pending_subscription_with_immutable_terms_and_history(): void
    {
        [$actor, $store] = $this->storeWithActiveProduct();
        $subscription = $store->createPending($this->definition(), $actor, 'create reviewed subscription terms');

        $row = DB::table('commercial_subscriptions')->where('id', $subscription->value)->first();
        self::assertNotNull($row);
        self::assertSame('pending_activation', $row->state);
        self::assertEquals(1, $row->revision);
        self::assertIsString($row->accepted_terms_fingerprint);
        self::assertSame(64, strlen($row->accepted_terms_fingerprint));
        self::assertSame(1, DB::table('commercial_subscription_history')->where('subscription_id', $subscription->value)->count());
        self::assertSame('commercial_subscriptions.create', $this->operations[count($this->operations) - 1]);
    }

    public function test_enforces_the_authoritative_subscription_state_graph_and_revision(): void
    {
        [$actor, $store] = $this->storeWithActiveProduct();
        $subscription = $store->createPending($this->definition(), $actor, 'create subscription lifecycle fixture');

        self::assertSame(2, $store->transition($subscription, 1, CommercialSubscriptionState::Trial, $actor, 'activate eligible trial'));
        self::assertSame(3, $store->transition($subscription, 2, CommercialSubscriptionState::GracePeriod, $actor, 'enter approved grace period'));
        self::assertSame(4, $store->transition($subscription, 3, CommercialSubscriptionState::Suspended, $actor, 'suspend subscription'));
        self::assertSame(5, $store->transition($subscription, 4, CommercialSubscriptionState::Active, $actor, 'restore eligible subscription'));
        self::assertSame(6, $store->transition($subscription, 5, CommercialSubscriptionState::Cancelled, $actor, 'cancel subscription at governed boundary'));

        try {
            $store->transition($subscription, 6, CommercialSubscriptionState::Active, $actor, 'reject terminal revival');
            self::fail('A cancelled subscription was revived.');
        } catch (InvalidArgumentException $exception) {
            self::assertStringContainsString('transition', strtolower($exception->getMessage()));
        }
        self::assertSame(6, DB::table('commercial_subscriptions')->where('id', $subscription->value)->value('revision'));
        self::assertSame(6, DB::table('commercial_subscription_history')->where('subscription_id', $subscription->value)->count());
    }

    public function test_rejects_stale_revision_duplicate_open_base_and_ineligible_product(): void
    {
        [$actor, $store] = $this->storeWithActiveProduct();
        $definition = $this->definition();
        $first = $store->createPending($definition, $actor, 'create first subscription');

        try {
            $store->transition($first, 99, CommercialSubscriptionState::Active, $actor, 'reject stale revision');
            self::fail('A stale subscription revision was accepted.');
        } catch (InvalidArgumentException $exception) {
            self::assertStringContainsString('unavailable', strtolower($exception->getMessage()));
        }

        try {
            $store->createPending($definition, $actor, 'reject duplicate open subscription');
            self::fail('A duplicate open base subscription was accepted.');
        } catch (InvalidArgumentException $exception) {
            self::assertStringContainsString('open commercial subscription', strtolower($exception->getMessage()));
        }

        try {
            $store->createPending(new CommercialSubscriptionDefinition(
                $definition->family, 'subject.other', $definition->commercialAccountReference,
                'missing.product', 1, $definition->acceptedTerms, $definition->effectiveFrom,
            ), $actor, 'reject unavailable product');
            self::fail('A subscription for an ineligible product was accepted.');
        } catch (InvalidArgumentException $exception) {
            self::assertStringContainsString('product', strtolower($exception->getMessage()));
        }
    }

    public function test_rejects_a_product_from_the_other_subscription_family(): void
    {
        [$actor, $store] = $this->storeWithActiveProduct();
        (new CommercialAccountStore($this))->register(new CommercialAccountDefinition(
            'commercial-account:provider-1', 'sub-portal:provider-1',
        ), $actor, 'register provider subscription account');

        try {
            $store->createPending(new CommercialSubscriptionDefinition(
                CommercialSubscriptionFamily::ServiceProvider,
                'sub-portal:provider-1',
                'commercial-account:provider-1',
                'customer.base',
                1,
                ['price_reference' => 'approved.price.v1', 'policy_reference' => 'approved.policy.v1',
                    'terms_reference' => 'approved.terms.v1'],
                new DateTimeImmutable('2028-01-01T00:00:00+00:00'),
                new DateTimeImmutable('2029-01-01T00:00:00+00:00'),
            ), $actor, 'reject product from another subscription family');
            self::fail('A subscription used a product from another subscription family.');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('Commercial subscription product is not eligible.', $exception->getMessage());
        }
    }

    public function test_expiration_transition_requires_the_effective_term_to_end(): void
    {
        [$actor, $store] = $this->storeWithActiveProduct();
        $subscription = $store->createPending(new CommercialSubscriptionDefinition(
            CommercialSubscriptionFamily::Customer,
            'organization:customer-1',
            'commercial-account:customer-1',
            'customer.base',
            1,
            ['price_reference' => 'approved.price.v1', 'policy_reference' => 'approved.policy.v1',
                'terms_reference' => 'approved.terms.v1'],
            now()->subYear()->toDateTimeImmutable(),
            now()->addYear()->toDateTimeImmutable(),
        ), $actor, 'create non-expired subscription');

        try {
            $store->transition($subscription, 1, CommercialSubscriptionState::Expired,
                $actor, 'reject early subscription expiration');
            self::fail('A non-expired subscription was marked expired.');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('Commercial subscription validity has not expired.', $exception->getMessage());
        }

        DB::table('commercial_subscriptions')->where('id', $subscription->value)->update([
            'effective_until' => now()->subMinute(),
        ]);
        self::assertSame(2, $store->transition($subscription, 1, CommercialSubscriptionState::Expired,
            $actor, 'expire ended subscription term'));
    }

    public function test_trial_cannot_be_reactivated_after_a_previous_trial_for_the_same_subject_and_family(): void
    {
        [$actor, $store] = $this->storeWithActiveProduct();
        $first = $store->createPending($this->definition(), $actor, 'create first trial candidate');
        self::assertSame(2, $store->transition($first, 1, CommercialSubscriptionState::Trial,
            $actor, 'activate first trial'));
        self::assertSame(3, $store->transition($first, 2, CommercialSubscriptionState::Cancelled,
            $actor, 'end first trial arrangement'));

        $second = $store->createPending(new CommercialSubscriptionDefinition(
            CommercialSubscriptionFamily::Customer,
            'organization:customer-1',
            'commercial-account:customer-1',
            'customer.base',
            1,
            $this->definition()->acceptedTerms,
            new DateTimeImmutable('2030-01-01T00:00:00+00:00'),
            new DateTimeImmutable('2031-01-01T00:00:00+00:00'),
        ), $actor, 'create second commercial arrangement');

        $this->expectExceptionMessage('trial eligibility is unavailable');
        $store->transition($second, 1, CommercialSubscriptionState::Trial, $actor,
            'reject repeated trial activation');
    }

    public function test_schedules_a_non_overlapping_renewal_as_a_new_logical_subscription(): void
    {
        [$actor, $store] = $this->storeWithActiveProduct();
        $current = $store->createPending($this->definition(), $actor, 'create current subscription');
        $store->transition($current, 1, CommercialSubscriptionState::Active, $actor,
            'activate current subscription');

        $renewal = $store->scheduleRenewal(new CommercialSubscriptionRenewalDefinition(
            $current,
            new CommercialSubscriptionDefinition(
                CommercialSubscriptionFamily::Customer,
                'organization:customer-1',
                'commercial-account:customer-1',
                'customer.base',
                1,
                ['price_reference' => 'approved.price.v2', 'policy_reference' => 'approved.policy.v2'],
                new DateTimeImmutable('2029-01-01T00:00:00+00:00'),
                new DateTimeImmutable('2030-01-01T00:00:00+00:00'),
            ),
        ), $actor, 'schedule accepted renewal');

        self::assertSame('pending_activation', DB::table('commercial_subscriptions')
            ->where('id', $renewal->value)->value('state'));
        self::assertSame($current->value, DB::table('commercial_subscriptions')
            ->where('id', $renewal->value)->value('replaces_subscription_id'));
    }

    public function test_rejects_a_renewal_that_overlaps_the_current_term(): void
    {
        [$actor, $store] = $this->storeWithActiveProduct();
        $current = $store->createPending($this->definition(), $actor, 'create current subscription');
        $store->transition($current, 1, CommercialSubscriptionState::Active, $actor,
            'activate current subscription');

        $this->expectExceptionMessage('overlap');
        $store->scheduleRenewal(new CommercialSubscriptionRenewalDefinition(
            $current,
            new CommercialSubscriptionDefinition(
                CommercialSubscriptionFamily::Customer,
                'organization:customer-1',
                'commercial-account:customer-1',
                'customer.base',
                1,
                ['price_reference' => 'approved.price.v2'],
                new DateTimeImmutable('2028-06-01T00:00:00+00:00'),
                new DateTimeImmutable('2029-06-06T00:00:00+00:00'),
            ),
        ), $actor, 'reject overlapping renewal');
    }

    /** @return array{CanonicalIdentifier,CommercialSubscriptionStore} */
    private function storeWithActiveProduct(): array
    {
        $actor = CanonicalIdentifier::generate();
        $catalogue = new CommercialCatalogueDefinitionStore($this);
        $version = $catalogue->registerDraft(new CommercialCatalogueDefinition(
            CommercialCatalogueRecordType::Product, 'customer.base', 1,
            ['family' => 'customer', 'module_references' => [], 'entitlement_references' => [],
                'capacity_references' => [], 'compatibility_references' => [], 'allowed_addon_types' => [],
                'restriction_references' => [], 'override_references' => []],
        ), $actor, 'register subscription product');
        $catalogue->transitionVersion($version, 1, CommercialCatalogueVersionState::Published, $actor, 'publish subscription product');
        $catalogueIdValue = DB::table('commercial_catalogues')->where('stable_reference', 'customer.base')->value('id');
        self::assertIsString($catalogueIdValue);
        $catalogueId = CanonicalIdentifier::fromString($catalogueIdValue);
        $catalogue->transitionCatalogue($catalogueId, CommercialCatalogueRecordState::Active, $actor, 'activate subscription product');
        (new CommercialAccountStore($this))->register(new CommercialAccountDefinition(
            'commercial-account:customer-1', 'main-portal:direct',
        ), $actor, 'register customer subscription account');

        return [$actor, new CommercialSubscriptionStore($this)];
    }

    private function definition(): CommercialSubscriptionDefinition
    {
        return new CommercialSubscriptionDefinition(
            CommercialSubscriptionFamily::Customer,
            'organization:customer-1', 'commercial-account:customer-1', 'customer.base', 1,
            ['price_reference' => 'approved.price.v1', 'policy_reference' => 'approved.policy.v1',
                'terms_reference' => 'approved.terms.v1'],
            new DateTimeImmutable('2028-01-01T00:00:00+00:00'),
            new DateTimeImmutable('2029-01-01T00:00:00+00:00'),
        );
    }
}
